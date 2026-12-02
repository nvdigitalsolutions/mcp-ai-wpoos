#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Copy the conformance vectors from the TypeScript package, or verify they match.

The vectors have exactly one home — ``packages/nvoos-mcp-client/conformance/`` —
and this package carries a byte-copy so it can be tested and published without a
sibling checkout. Two homes are only safe with a drift gate, which is the same
discipline ``packages/nvoos-mcp-bridge/scripts/sync-from-bin.js`` applies to the
bridge shim: copy mechanically, and fail the build when the copy stops matching.

    python scripts/sync-vectors.py           # copy
    python scripts/sync-vectors.py --check   # verify only, exit 1 on drift
"""

from __future__ import annotations

import argparse
import sys
from pathlib import Path

# scripts/ -> package root -> packages/
PACKAGES = Path(__file__).resolve().parents[2]
CANONICAL = PACKAGES / "nvoos-mcp-client" / "conformance" / "wire.json"
COPY = Path(__file__).resolve().parents[1] / "conformance" / "wire.json"


def main(argv: list[str] | None = None) -> int:
    """Copy or verify the vector file.

    :param argv: CLI arguments.
    :returns: Process exit code.
    """
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument(
        "--check",
        action="store_true",
        help="verify the copy matches instead of writing it",
    )
    args = parser.parse_args(argv)

    if not CANONICAL.is_file():
        print(f"canonical vectors not found: {CANONICAL}", file=sys.stderr)
        print(
            "this script must run inside the monorepo, next to "
            "packages/nvoos-mcp-client",
            file=sys.stderr,
        )
        return 1

    if not args.check:
        COPY.parent.mkdir(parents=True, exist_ok=True)
        COPY.write_bytes(CANONICAL.read_bytes())
        print(f"copied {CANONICAL} -> {COPY}")
        return 0

    if not COPY.is_file():
        print(f"vector copy missing: {COPY}", file=sys.stderr)
        print("run: python scripts/sync-vectors.py", file=sys.stderr)
        return 1

    if COPY.read_bytes() != CANONICAL.read_bytes():
        print(
            "conformance vectors have drifted from the TypeScript package",
            file=sys.stderr,
        )
        print("run: python scripts/sync-vectors.py", file=sys.stderr)
        return 1

    print("conformance vectors match")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
