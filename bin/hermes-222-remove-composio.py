#!/usr/bin/env python3
"""Remove the composio MCP server block from ~/.hermes/config.yaml (Proposal 222).

Run on the host. Idempotent: if no composio block exists it exits 0.
Writes a timestamped backup of config.yaml before editing.
"""
import re
import shutil
import sys
import time
from pathlib import Path

CFG = Path.home() / ".hermes" / "config.yaml"


def main() -> int:
    if not CFG.exists():
        print(f"config not found: {CFG}", file=sys.stderr)
        return 2
    text = CFG.read_text(encoding="utf-8")
    lines = text.splitlines(keepends=True)

    # Find the "  composio:" key at 2-space indent inside mcp_servers.
    start = None
    for i, ln in enumerate(lines):
        if re.match(r"^\s{2}composio:\s*$", ln):
            start = i
            break
    if start is None:
        print("no composio block (already removed)")
        return 0

    # The block ends at the next line with indent <= 2 that is not a
    # continuation (i.e. next sibling key or a top-level key).
    end = start + 1
    while end < len(lines):
        ln = lines[end]
        if ln.strip() == "":
            end += 1
            continue
        indent = len(ln) - len(ln.lstrip(" "))
        if indent <= 2:
            break
        end += 1
    removed = lines[start:end]
    print("removing block:\n" + "".join(removed), file=sys.stderr)

    bak = CFG.with_suffix(".yaml.bak-222-%s" % time.strftime("%Y%m%d-%H%M%S"))
    shutil.copy2(CFG, bak)
    new = lines[:start] + lines[end:]
    CFG.write_text("".join(new), encoding="utf-8")
    CFG.chmod(0o600)

    try:
        import yaml
        yaml.safe_load(CFG.read_text(encoding="utf-8"))
        print(f"ok: composio removed; backup {bak}")
    except Exception as e:  # noqa: BLE001
        shutil.copy2(bak, CFG)
        print(f"ERROR: config no longer parses ({e}); restored backup", file=sys.stderr)
        return 1
    return 0


if __name__ == "__main__":
    sys.exit(main())
