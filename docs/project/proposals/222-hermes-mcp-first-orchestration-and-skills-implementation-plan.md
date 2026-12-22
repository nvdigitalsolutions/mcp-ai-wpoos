# Hermes Host — MCP-First Orchestration, Skills & BMAD/MAD Context — Implementation Plan

**Date:** 2026-12-21
**Status:** ✅ Implemented (2026-12-22) — Composio removed from the host, `hermes-mcp-orchestration` + `hermes-bmad-context` skills authored and synced, `.bmad/`+`.context/` synced. See §Results.
**Companion:** [222-hermes-mcp-first-orchestration-and-skills-proposal.md](./222-hermes-mcp-first-orchestration-and-skills-proposal.md)
**Runbook:** [docs/operations/fleet/hermes-cloudways-deployment.md](../../operations/fleet/hermes-cloudways-deployment.md)

---

## 0. Gate — pre-flight

```bash
PLINK="/c/Program Files/PuTTY/plink.exe"
KEY="/path/to/hermes_private_key.ppk"
HOST="<ssh-user>@<host-ip>"

# 0.a backup ~/.hermes (rollback point)
"$PLINK" -ssh -P <ssh-port> -batch -i "$KEY" "$HOST" \
  'cd ~ && tar czf ~/hermes-backup-$(date +%Y%m%d-%H%M%S).tar.gz .hermes && ls -lh ~/hermes-backup-*.tar.gz | tail -1'

# 0.b inventory of composio refs (must be removed)
"$PLINK" -ssh -P <ssh-port> -batch -i "$KEY" "$HOST" \
  'grep -rn "composio" ~/.hermes/config.yaml ~/.hermes/skills --include="*.md" --include="*.yaml" 2>/dev/null | grep -v ".archive" | head'

# 0.c MCP servers currently enabled
"$PLINK" -ssh -P <ssh-port> -batch -i "$KEY" "$HOST" \
  '/opt/hermes/.venv/bin/python3 -c "import yaml;d=yaml.safe_load(open(\"<hermes-home>/.hermes/config.yaml\"));[print(k,v.get(\"enabled\")) for k,v in (d.get(\"mcp_servers\") or {}).items()]"'
```

**Exit gate:** backup exists; composio refs enumerated; enabled MCP servers recorded.

---

## Phase 1 — Remove Composio from the host (Proposal 222 A)

1. Remove the `composio:` block (command/args/enabled) from `~/.hermes/config.yaml`.
2. `rm -rf ~/.hermes/scripts/composio-bridge ~/.hermes/skills/.archive/composio-cli`.
3. Scrub `~/.hermes/skills/.usage.json` composio entries (keep valid JSON).
4. Rewrite the composio example in `~/.hermes/skills/hermes/hermes-server-diagnostics/SKILL.md`.
5. **Do not** touch repo `docs/features/integrations/composio-connect.md` or the WordPress addon.

**Verify:** `grep -rn composio ~/.hermes/config.yaml ~/.hermes/skills` (excl. `.archive`) -> empty; `cloudways` + `nv-oos-console-nixenv-agent` still `tools/list` OK.

---

## Phase 2 — `hermes-mcp-orchestration` skill (Proposal 222 B)

Create in repo `.agents/skills/hermes-mcp-orchestration/`:

```
SKILL.md                       # <= ~200 lines: routing table + rules
reference/servers.md           # per-server notes (progressive disclosure)
```

SKILL.md frontmatter + body must cover:

- **When to use** (description frontmatter).
- **Server routing table:** `cloudways` (Cloudways account), `nv-oos-<site>-agent`
  (that WordPress site), `nv-oos-console-*` (the console), `wordpress-mcp-*`.
- **Discovery -> call:** `tools/list` -> pick tool -> `tools/call`; confirm
  before any write.
- **Allowlist contract:** out-of-allowlist = denied -> stop, do not retry.
- **Discipline:** read-first; batch independent reads; cache static reads;
  serialise writes; never auto-execute destructive tools.

**Checks:** `node bin/sync-skills-to-hermes.js --names=hermes-mcp-orchestration`
(or the full sync) -> host `~/.hermes/skills/hermes-mcp-orchestration/SKILL.md`
exists; `npm run validate:skills` (description budget < 46 KB).

---

## Phase 3 — `hermes-bmad-context` skill + BMAD/.context sync (Proposal 222 C)

Create in repo `.agents/skills/hermes-bmad-context/`:

```
SKILL.md                       # how to run a BMAD role/phase
reference/bmad-agents.md       # the 6 roles (from .bmad/agents/*.yaml)
reference/bmad-teams.md        # .bmad/teams/feature-development.yaml
reference/context/README.md    # points at the synced .context/ files
```

Sync target: extend `bin/sync-skills-to-hermes.js` (or a sibling) so the host
also receives the `.bmad/` YAMLs and the `.context/*.md` files (as reference
files; repo is source of truth — host is a synced view).

**Checks:** host `~/.hermes/skills/hermes-bmad-context/` has SKILL.md +
reference/*; a session can read its `.bmad/` YAML + cited `.context/` file.

---

## Phase 4 — Verification + record (Proposal 222 D)

| Check | Command / place | Expected |
|---|---|---|
| No composio refs | `grep -rn composio ~/.hermes/config.yaml ~/.hermes/skills` (excl. `.archive`) | empty |
| Config parses | `python3 -c "import yaml; yaml.safe_load(open(...))"` | OK |
| cloudways MCP | `tools/list` via session | 200 |
| nv-oos operator loop | `tools/list` / `tools/call` | allowlisted 200, denied denied |
| Orchestration skill | host skill list | `hermes-mcp-orchestration` present |
| BMAD skill + context | host `~/.hermes/skills/hermes-bmad-context/` | SKILL.md + reference/* |

Record results in this plan, the runbook (§ new), and the host skill
reference (`nv-digital-cloudways-wpcli/reference/hermes-cloudways-host.md`).

---

## Rollback

- Restore the Phase 0 backup: `tar xzf ~/hermes-backup-*.tar.gz -C ~`
  (restores `config.yaml`, skills, scripts).
- Skills: delete the new `~/.hermes/skills/hermes-mcp-orchestration` and
  `hermes-bmad-context` dirs; re-sync.
- Never `kill -9` the WebUI/gateway from SSH (drops the tunnel; 218 §3).

---

## Task checklist

- [x] T0-01 backup `~/.hermes` + enumerate composio refs + enabled MCP servers
- [x] T1-01 remove composio block from config.yaml
- [x] T1-02 remove composio-bridge + archived skill + .usage.json refs
- [x] T1-03 rewrite hermes-server-diagnostics composio example
- [x] T2-01 author `.agents/skills/hermes-mcp-orchestration/`
- [x] T2-02 sync + verify on host
- [x] T3-01 author `.agents/skills/hermes-bmad-context/`
- [x] T3-02 extend skill sync for `.bmad/` + `.context/`
- [x] T3-03 sync + verify
- [x] T4-01 run the verification matrix
- [x] T4-02 record in plan + runbook + host skill reference

---

## Decisions

| ID | Decision | Recommendation |
|---|---|---|
| D-1 | Remove Composio from the host only (keep repo addon)? | **Yes** |
| D-2 | `hermes-mcp-orchestration` + `hermes-bmad-context` skills in `.agents/skills/`? | **Yes** |
| D-3 | Sync `.bmad/` + `.context/` via the existing sync path? | **Yes** |
| D-4 | Repo = source of truth for context; host = synced view? | **Yes** |

---

## Results (2026-12-22)

Executed on the live host (`<hermes-host>`). Backup: `~/hermes-backup-20261222-015326.tar.gz` (110 MB, verified).

| Task | Outcome |
|---|---|
| T0-01 | ✅ backup verified; composio refs enumerated; MCP servers: `cloudways` + `nv-oos-console-nixenv-agent` enabled |
| T1-01 | ✅ `composio:` block removed from `config.yaml` (backup `config.yaml.bak-222-*`); config parses |
| T1-02 | ✅ `scripts/composio-bridge/` + `.archive/composio-cli/` removed; `.usage.json` cleaned (86→84 keys) |
| T1-03 | ✅ `hermes-server-diagnostics` composio example rewritten to generic MCP-disabled wording |
| T2-01 | ✅ `.agents/skills/hermes-mcp-orchestration/` — SKILL.md + `reference/servers.md` |
| T2-02 | ✅ synced to host `~/.hermes/skills/hermes-mcp-orchestration/` (SKILL.md via WebUI API; `reference/servers.md` via SSH) |
| T3-01 | ✅ `.agents/skills/hermes-bmad-context/` — SKILL.md + `reference/bmad-agents.md` + `reference/bmad-teams.md` + `reference/context/` |
| T3-02 | ✅ `bin/hermes-222-sync-bmad-context.sh` (SSH copy of `.bmad/` + `.context/`; WebUI save API can't upload reference files) |
| T3-03 | ✅ host `~/.hermes/skills/hermes-bmad-context/reference/` — 6 agent YAMLs, 1 team, 15 context files |
| T4-01 | ✅ verification matrix: no composio in config/skills (excl. `.archive`); config parses; 6 MCP servers intact; both skills present |
| T4-02 | ✅ recorded here + host reference |

**Verification evidence:**
- `grep -rn -i composio ~/.hermes/config.yaml ~/.hermes/skills` (excl. `.archive`) → empty; the only remaining matches are in the synced `.context/tool-registry.md` (the untouched WordPress Pro Composio *addon*).
- `mcp_servers` keys after: `nv-oos-sophie-agent`, `nv-oos-console-taskmaster-agent`, `nv-oos-console-nixenv-agent`, `nv-oos-nugl-garden-agent`, `nv-oos-eca-coordinator-agent`, `cloudways` (composio gone).
- Host skill dirs: `hermes-mcp-orchestration/` (SKILL.md + reference/servers.md), `hermes-bmad-context/` (SKILL.md + reference/).

**Helpers added** (repo `bin/`): `hermes-222-remove-composio.py`, `hermes-222-rewrite-diagnostics-skill.py`, `hermes-222-sync-bmad-context.sh`.
