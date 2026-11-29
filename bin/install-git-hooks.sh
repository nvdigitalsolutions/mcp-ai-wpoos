#!/usr/bin/env bash
#
# Opt this clone into the repository's shared git hooks.
#
# Git only reads hooks from .git/hooks by default, which is not versioned.
# core.hooksPath points it at .githooks/ instead, so every developer who runs
# this script gets the same hooks and picks up changes on the next pull.
#
# Usage: bash bin/install-git-hooks.sh [--force]
#
# @package WP_MCP_AI
#

set -euo pipefail

ROOT_DIR="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT_DIR"

HOOKS_DIR=".githooks"
FORCE=0

for arg in "$@"; do
	case "$arg" in
		--force) FORCE=1 ;;
		*)
			echo "Unknown argument: $arg" >&2
			echo "Usage: bash bin/install-git-hooks.sh [--force]" >&2
			exit 2
			;;
	esac
done

if [ ! -d "$HOOKS_DIR" ]; then
	echo "No $HOOKS_DIR directory in $ROOT_DIR." >&2
	exit 1
fi

if ! git rev-parse --is-inside-work-tree >/dev/null 2>&1; then
	echo "$ROOT_DIR is not a git work tree." >&2
	exit 1
fi

current="$(git config --get core.hooksPath || true)"

if [ "$current" = "$HOOKS_DIR" ]; then
	echo "Git hooks already installed (core.hooksPath=$HOOKS_DIR)."
	exit 0
fi

if [ -n "$current" ] && [ "$FORCE" -eq 0 ]; then
	echo "core.hooksPath is already set to '$current'." >&2
	echo "Re-run with --force to replace it with '$HOOKS_DIR'." >&2
	exit 1
fi

# Git for Windows runs hooks through its bundled shell, so the bit is advisory
# there, but it is required on Linux and macOS checkouts of the same tree.
chmod +x "$HOOKS_DIR"/* 2>/dev/null || true

git config core.hooksPath "$HOOKS_DIR"

echo "Installed: core.hooksPath=$HOOKS_DIR"
echo "Active hooks:"
for hook in "$HOOKS_DIR"/*; do
	[ -f "$hook" ] || continue
	case "$hook" in
		*.txt) continue ;;
	esac
	echo "  $(basename "$hook")"
done

echo
echo "Verify the rules with: bash bin/check-commit-identity.sh --selftest"
