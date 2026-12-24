#!/usr/bin/env bash
#
# check-no-host-identifiers.sh — fail the build if host/SSH secrets or
# infrastructure identifiers leak back into the repository.
#
# The repo is PUBLIC. Proposal docs and runbooks routinely reference a
# managed Hermes host (SSH user, host IP, SSH port, home directory, Cloudways
# server/app id, the public WebUI hostname, and the dedicated private-key
# comment). Those are not product facts — they belong in the operator's
# password manager and the machine-local skill reference, never in a commit.
#
# Two complementary layers are enforced:
#
#   1. GENERIC patterns that are safe to hard-code here because they do not
#      contain any real value: any `ssh-rsa ... rsa-key-<digits>` key comment,
#      any SSH user@IPv4 form in a markdown/bash fence, any
#      `https://<name>-<digits>-<digits>.cloudwaysagents.com` host, and the
#      bare IPv4 of the known host is supplied by the caller, not this file.
#
#   2. A DENYLIST of real identifiers read from
#        - the file named by --denylist, or
#        - $HOST_IDENTIFIER_DENYLIST (a newline-separated list), or
#        - the machine-local file .githooks/host-identifiers.txt (if present;
#          it is gitignored and never committed).
#      The real values therefore live in CI secrets or a local untracked file
#      rather than in the repository itself.
#
# Scope: markdown docs, YAML/JSON config, extension manifests, and shell
# scripts under docs/, .context/, extensions/, .github/, and the root config
# files. Test fixtures and vendored trees are skipped.
#
# Usage
#   bin/check-no-host-identifiers.sh                # scan tracked tree
#   bin/check-no-host-identifiers.sh --staged       # scan staged changes only
#   bin/check-no-host-identifiers.sh --file <path>  # scan one file
#   bin/check-no-host-identifiers.sh --denylist <f> # explicit denylist file
#   bin/check-no-host-identifiers.sh --selftest     # fixture table, no repo
#
# Exit
#   0  clean
#   1  at least one identifier found
#   2  usage or internal error
#
# @package WP_MCP_AI
# SPDX-License-Identifier: GPL-3.0-or-later

set -uo pipefail

MODE="changed"
BASE_REF=""
DENYLIST_FILE=""
ONE_FILE=""
QUIET=0
ERROR_COUNT=0
REPORTED=0
MAX_REPORT=200

DEFAULT_LOCAL_DENYLIST=".githooks/host-identifiers.txt"

die() {
	printf 'check-no-host-identifiers: %s\n' "$1" >&2
	exit 2
}

usage() {
	sed -n 's/^# \{0,1\}//p' "$0" | sed -n '1,40p'
	exit 2
}

while [ $# -gt 0 ]; do
	case "$1" in
		--staged) MODE="staged"; shift ;;
		--tree) MODE="tree"; shift ;;
		--changed) MODE="changed"; shift; [ $# -gt 0 ] && { BASE_REF="$1"; shift; } ;;
		--file) [ $# -ge 2 ] || die "--file needs a path"; ONE_FILE="$2"; MODE="one"; shift 2 ;;
		--denylist) [ $# -ge 2 ] || die "--denylist needs a file"; DENYLIST_FILE="$2"; shift 2 ;;
		--quiet) QUIET=1; shift ;;
		--selftest) MODE="selftest"; shift ;;
		--help|-h) usage ;;
		*) die "unknown argument: $1" ;;
	esac
done

# ---------------------------------------------------------------------------
# Generic patterns — no real secret values in this file.
# ---------------------------------------------------------------------------

# A dedicated RSA key comment of the form `rsa-key-YYYYMMDD`.
GENERIC_KEY_COMMENT='rsa-key-[0-9]{8}'

# A Cloudways "agent" hostname: <name>-<digits>-<digits>.cloudwaysagents.com
GENERIC_AGENT_HOST='[a-z0-9-]+-[0-9]+-[0-9]+\.cloudwaysagents\.com'

# An ssh user@IPv4 literal, as used in plink/ssh command lines in docs.
GENERIC_SSH_TARGET='[a-z][a-z0-9._-]*@[0-9]{1,3}(\.[0-9]{1,3}){3}'

# (The key filename alone is an acceptable placeholder when the directory is
# generic, e.g. /path/to/hermes_private_key.ppk; only a real absolute home
# path is a problem, which the denylist covers.)

# ---------------------------------------------------------------------------
# Denylist of real identifiers (one per line, "#" comments allowed).
# ---------------------------------------------------------------------------

DENYLIST_ENTRIES=()
load_denylist() {
	local raw=""
	if [ -n "$DENYLIST_FILE" ]; then
		[ -f "$DENYLIST_FILE" ] || die "denylist file not found: $DENYLIST_FILE"
		raw="$(cat "$DENYLIST_FILE")"
	elif [ -n "${HOST_IDENTIFIER_DENYLIST:-}" ]; then
		raw="$HOST_IDENTIFIER_DENYLIST"
	elif [ -f "$DEFAULT_LOCAL_DENYLIST" ]; then
		raw="$(cat "$DEFAULT_LOCAL_DENYLIST")"
	fi

	[ -n "$raw" ] || return 0
	while IFS= read -r line; do
		line="${line%%#*}"
		# trim surrounding whitespace
		line="$(printf '%s' "$line" | sed -e 's/^[[:space:]]*//' -e 's/[[:space:]]*$//')"
		[ -n "$line" ] || continue
		DENYLIST_ENTRIES+=("$line")
	done <<< "$raw"
}

# Escape a literal string for use in a POSIX-extended regex.
escape_regex() {
	printf '%s' "$1" | sed -e 's/[][\.^$*+?(){}|/]/\\&/g'
}

report_hit() {
	local file="$1"
	local pattern="$2"
	local hit="$3"
	local label="$4"
	ERROR_COUNT=$((ERROR_COUNT + 1))
	if [ "$QUIET" -eq 1 ] || [ "$REPORTED" -ge "$MAX_REPORT" ]; then
		return 0
	fi
	REPORTED=$((REPORTED + 1))
	printf 'ERROR %s: %s\n' "$file" "$label" >&2
	printf '      %s\n' "$hit" >&2
}

# Check one file against every pattern. $2 = label prefix (for the report).
scan_file() {
	local file="$1"
	[ -f "$file" ] || return 0

	local generic_pat label hit
	local p
	# Generic patterns (ERE, -I skips binary, -n line numbers).
	check_generic() {
		generic_pat="$1"
		label="$2"
		if hit=$(grep -nIE -- "$generic_pat" "$file" 2>/dev/null); then
			while IFS= read -r line; do
				report_hit "$file" "$generic_pat" "$line" "$label"
			done <<< "$hit"
		fi
	}

	check_generic "$GENERIC_KEY_COMMENT" "dedicated SSH key comment (rsa-key-YYYYMMDD) found; use a generic description"
	check_generic "$GENERIC_AGENT_HOST" "Cloudways Hermes hostname found; use <hermes-host>"
	check_generic "$GENERIC_SSH_TARGET" "SSH user@IPv4 target found; use <ssh-user>@<host-ip>:<ssh-port>"

	# Denylist patterns (fixed-string, case-insensitive).
	local entry
	for entry in "${DENYLIST_ENTRIES[@]}"; do
		[ -n "$entry" ] || continue
		if hit=$(grep -nIFi -- "$entry" "$file" 2>/dev/null); then
			while IFS= read -r line; do
				report_hit "$file" "$entry" "$line" "denylisted host identifier: $entry"
			done <<< "$hit"
		fi
	done
}

# Files to scan.
list_targets() {
	case "$MODE" in
		one)
			printf '%s\n' "$ONE_FILE"
			;;
		staged)
			git diff --cached --name-only --diff-filter=AM 2>/dev/null
			;;
		changed)
			# Default CI mode: only files changed against the base (fast).
			if [ -n "$BASE_REF" ]; then
				git diff --name-only --diff-filter=AM "$BASE_REF"...HEAD 2>/dev/null
			else
				git diff --name-only --diff-filter=AM origin/HEAD...HEAD 2>/dev/null \
					|| git diff --name-only --diff-filter=AM HEAD~1 HEAD 2>/dev/null
			fi
			;;
		tree)
			git ls-files 2>/dev/null
			;;
	esac
}

should_skip() {
	case "$1" in
		tests/fixtures/*|*/tests/fixtures/*|vendor/*|*/vendor/*|node_modules/*|*/node_modules/*) return 0 ;;
	esac
	return 1
}

select_target() {
	case "$1" in
		docs/*|.context/*|extensions/*|.github/*|README.md|AGENTS.md|CLAUDE.md|CONTRIBUTING.md) return 0 ;;
		*.md|*.markdown|*.yaml|*.yml|*.json|*.sh) return 0 ;;
	esac
	return 1
}

# ---------------------------------------------------------------------------
# Selftest — fixture table, no repository needed.
# ---------------------------------------------------------------------------
selftest() {
	local tmpdir fail=0
	tmpdir="$(mktemp -d)"
	mkdir -p "$tmpdir"
	cleanup() { rm -rf "$tmpdir"; }
	trap cleanup EXIT

	# Positive fixtures: must match. These are SYNTHETIC values shaped like the
	# real ones -- never copy a real host identifier into this file.
	local bad
	for bad in \
		'key comment rsa-key-20991231' \
		'https://example-0000000-000.cloudwaysagents.com:9610' \
		'exampleuser@203.0.113.10' \
		'ssh -p 2222 exampleuser@203.0.113.10' ; do
		printf '%s\n' "$bad" > "$tmpdir/fixture.txt"
		DENYLIST_ENTRIES=()
		ERROR_COUNT=0; REPORTED=0; QUIET=1
		scan_file "$tmpdir/fixture.txt"
		if [ "$ERROR_COUNT" -eq 0 ]; then
			echo "selftest FAIL: expected a hit for: $bad" >&2
			fail=1
		fi
	done

	# Negative fixtures: must be clean.
	local good
	for good in \
		'<ssh-user>@<host-ip>:<ssh-port>' \
		'https://<hermes-host>:9610' \
		'key in the operator key store' ; do
		printf '%s\n' "$good" > "$tmpdir/fixture.txt"
		DENYLIST_ENTRIES=()
		ERROR_COUNT=0; REPORTED=0; QUIET=1
		scan_file "$tmpdir/fixture.txt"
		if [ "$ERROR_COUNT" -ne 0 ]; then
			echo "selftest FAIL: unexpected hit for: $good" >&2
			fail=1
		fi
	done

	if [ "$fail" -eq 0 ]; then
		echo "check-no-host-identifiers: selftest OK"
		exit 0
	fi
	exit 1
}

if [ "$MODE" = "selftest" ]; then
	selftest
fi

load_denylist

# ---------------------------------------------------------------------------
# Run.
# ---------------------------------------------------------------------------
while IFS= read -r f; do
	[ -n "$f" ] || continue
	[ -f "$f" ] || continue
	should_skip "$f" && continue
	select_target "$f" || continue
	scan_file "$f"
done < <(list_targets)

if [ "$ERROR_COUNT" -eq 0 ]; then
	echo "check-no-host-identifiers: clean (${#DENYLIST_ENTRIES[@]} denylist entries)"
	exit 0
fi

if [ "$QUIET" -ne 1 ]; then
	printf '\n%d host identifier(s) found. Replace real values with placeholders\n' "$ERROR_COUNT" >&2
	printf '(<ssh-user>, <host-ip>, <ssh-port>, <hermes-home>, <hermes-host>,\n' >&2
	printf '<server-id>/<app-id>) and keep the real values in the operator\n' >&2
	printf 'password manager / machine-local skill reference.\n' >&2
fi
exit 1
