#!/usr/bin/env python3
"""Rewrite the composio example in the host hermes-server-diagnostics SKILL.md.

Proposal 222 Phase 1 step 4: the diagnostics skill still references a
"composio bridge". Replace it with generic MCP-disabled wording.
Idempotent.
"""
from pathlib import Path

SKILL = Path.home() / ".hermes" / "skills" / "hermes" / "hermes-server-diagnostics" / "SKILL.md"

OLD = (
    "- **Missing MCP bridge/watchdog processes may be by-design:** absence of "
    "`mcp_stdio_watchdog` / `npx mcp-remote` / composio bridge processes in `ps` "
    "is not automatically a crash \u2014 check `mcp_servers.<name>.enabled` in "
    "`config.yaml` first. Disabled stdio servers spawn nothing and contribute no "
    "tools to sessions. (At various times all five NV oOS bridges and the "
    "composio bridge have been `enabled: false` \u2014 verify flags at runtime, "
    "never assume \"configured\" means \"enabled\".)"
)
NEW = (
    "- **Missing MCP bridge/watchdog processes may be by-design:** absence of "
    "`mcp_stdio_watchdog` / `npx mcp-remote` bridge processes in `ps` is not "
    "automatically a crash \u2014 check `mcp_servers.<name>.enabled` in "
    "`config.yaml` first. Disabled stdio servers spawn nothing and contribute no "
    "tools to sessions. (At various times the NV oOS bridges have been "
    "`enabled: false` \u2014 verify flags at runtime, never assume \"configured\" "
    "means \"enabled\".)"
)


def main() -> None:
    text = SKILL.read_text(encoding="utf-8")
    if "composio" not in text.lower():
        print("diagnostics skill: no composio refs (already clean)")
        return
    if OLD not in text:
        print("WARNING: expected composio sentence not found verbatim", flush=True)
        # Fall back: report the offending line.
        for ln in text.splitlines():
            if "composio" in ln.lower():
                print("OFFENDING:", ln[:160])
        return
    SKILL.write_text(text.replace(OLD, NEW), encoding="utf-8")
    print("diagnostics skill: composio example rewritten")


if __name__ == "__main__":
    main()
