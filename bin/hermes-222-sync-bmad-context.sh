#!/usr/bin/env bash
#
# hermes-222-sync-bmad-context.sh — push the repo's .bmad/ YAMLs and .context/
# markdown files to the Hermes host's hermes-bmad-context skill reference dir.
#
# Why a sibling script (not the WebUI skill sync): POST /api/skills/save only
# writes SKILL.md — extra reference files cannot be uploaded (see
# bin/hermes-skill-sync.js). So the .bmad//.context/ reference files are copied
# over SSH. The repo is the source of truth; the host is a synced view.
#
# Usage (env-driven; no host values in this repo):
#   HERMES_SSH_HOST=<ssh-user>@<host-ip> \
#   HERMES_SSH_PORT=<ssh-port> \
#   HERMES_SSH_KEY=/path/to/hermes_private_key.ppk \
#   PLINK="/c/Program Files/PuTTY/plink.exe" \
#     bash bin/hermes-222-sync-bmad-context.sh [--dry-run]
#
# Files land at:
#   ~/.hermes/skills/hermes-bmad-context/reference/bmad/agents/*.yaml
#   ~/.hermes/skills/hermes-bmad-context/reference/bmad/teams/feature-development.yaml
#   ~/.hermes/skills/hermes-bmad-context/reference/context/*.md
#
# @package WP_MCP_AI
# SPDX-License-Identifier: GPL-3.0-or-later

set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
PLINK="${PLINK:-plink}"
HOST="${HERMES_SSH_HOST:-}"
PORT="${HERMES_SSH_PORT:-}"
KEY="${HERMES_SSH_KEY:-}"
DRY_RUN=0

for arg in "$@"; do
	case "$arg" in
		--dry-run) DRY_RUN=1 ;;
		*) echo "unknown argument: $arg" >&2; exit 2 ;;
	esac
done

[ -n "$HOST" ] || { echo "ERROR: HERMES_SSH_HOST is not set (<ssh-user>@<host-ip>)" >&2; exit 1; }
[ -n "$PORT" ] || { echo "ERROR: HERMES_SSH_PORT is not set" >&2; exit 1; }
[ -n "$KEY" ]  || { echo "ERROR: HERMES_SSH_KEY is not set (path to the .ppk)" >&2; exit 1; }

REMOTE_ROOT="~/.hermes/skills/hermes-bmad-context/reference"
BMAD_AGENTS="$ROOT_DIR/.bmad/agents"
BMAD_TEAMS="$ROOT_DIR/.bmad/teams"
CONTEXT="$ROOT_DIR/.context"

run_remote() {
	MSYS_NO_PATHCONV=1 MSYS2_ARG_CONV_EXCL='*' "$PLINK" -ssh -P "$PORT" -batch -i "$KEY" "$HOST" "$1"
}

echo "Syncing .bmad/ + .context/ -> ${HOST}:${REMOTE_ROOT}"

# Ensure remote dirs exist.
if [ "$DRY_RUN" -eq 0 ]; then
	run_remote "mkdir -p ${REMOTE_ROOT}/bmad/agents ${REMOTE_ROOT}/bmad/teams ${REMOTE_ROOT}/context"
fi

# Copy the .bmad agent YAMLs + team + context markdown.
# Each file is streamed over the existing ssh session via stdin on a tar pipe
# to avoid CRLF/heredoc issues.
copy_tree() {
	local src="$1" dest="$2" glob="$3"
	local files
	files=$(cd "$src" && ls $glob 2>/dev/null || true)
	[ -n "$files" ] || { echo "  (no files for $src/$glob)"; return 0; }
	if [ "$DRY_RUN" -eq 1 ]; then
		echo "  would copy $src/$glob -> $dest ($(printf '%s\n' "$files" | wc -l | tr -d ' ') file(s))"
		return 0
	fi
	# tar stream (strip CR on the remote via -O copy of text files is unnecessary:
	# the repo checkout may be CRLF on Windows, so normalise with tr -d '\r').
	local tmp; tmp=$(mktemp -d)
	cp $src/$glob "$tmp/" 2>/dev/null || true
	for f in "$tmp"/*; do
		[ -f "$f" ] || continue
		tr -d '\r' < "$f" | run_remote "cat > ${dest}/$(basename "$f")"
	done
	rm -rf "$tmp"
	echo "  copied $(printf '%s\n' "$files" | wc -l | tr -d ' ') file(s) -> $dest"
}

copy_tree "$BMAD_AGENTS" "${REMOTE_ROOT}/bmad/agents" "*.yaml"
copy_tree "$BMAD_TEAMS"  "${REMOTE_ROOT}/bmad/teams"  "*.yaml"
copy_tree "$CONTEXT"     "${REMOTE_ROOT}/context"     "*.md"

echo "Done. Verify on host: ls -R ${REMOTE_ROOT}"
