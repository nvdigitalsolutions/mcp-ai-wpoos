#!/usr/bin/env bash
#
# Reject placeholder or unverifiable git identities.
#
# An agent or unattended session that never sets user.name/user.email falls
# back to a placeholder such as "x <x@x>". GitHub matches a commit's author
# email to a GitHub account, so that placeholder credits an unrelated account
# as a contributor. It gets worse on merge: a squash merge copies the
# Co-authored-by trailers out of the pull request's branch commits into the
# commit it writes on the default branch, where the credit can only be undone
# by rewriting history.
#
# This checker validates three identities per commit -- author, committer and
# every Co-authored-by trailer -- and rejects:
#
#   * an email with no "@" or with an empty local part,
#   * a domain with no dot                      (x@x)
#   * a top-level domain under two letters      (a@b.c)
#   * a reserved / special-use domain           (example.com, *.test,
#                                                *.invalid, *.localhost,
#                                                *.localdomain, *.example)
#   * an empty name or a one-character name     (x <x@x>)
#
# Modes
#   --commit-msg <file>  git commit-msg hook. Also validates the identity that
#                        is about to be recorded, so a misconfigured machine
#                        stops before the commit exists.
#   --range <rev>        every commit in <rev>, e.g. origin/main..HEAD.
#   --shas <file>        exactly the revisions listed in <file>, one per line.
#                        CI uses this: the pack is ~40 GiB, so a full clone
#                        never finishes and ancestry ranges are unavailable.
#   --all                every commit reachable from HEAD (audit; slower).
#   --last               HEAD only (default).
#   --selftest           run the fixture table and exit. No repository needed.
#
# Options
#   --allowlist <file>   Extra accepted emails, one per line ("#" comments).
#                        Defaults to .githooks/identity-allowlist.txt.
#   --quiet              Count problems without printing each one.
#
# Exit codes
#   0  no problems
#   1  at least one identity problem
#   2  usage or internal error
#
# Performance note: --all walks ~25k commits here, so the per-identity helpers
# return through globals (TRIMMED, LOWER, IDENTITY_PROBLEM) instead of stdout.
# Command substitution would fork a subshell per identity, which is bearable on
# Linux and unusable on Cygwin (Git for Windows). Keep the hot path fork-free.
#
# @package WP_MCP_AI
#

set -uo pipefail

# Reserved / special-use domains (RFC 2606, RFC 6761, RFC 6762).
# Matched as exact domains, or as a suffix on a subdomain.
RESERVED_EXACT="example.com example.net example.org example localhost invalid test"
RESERVED_SUFFIX=".test .invalid .localhost .localdomain .example .example.com .example.net .example.org"

DEFAULT_ALLOWLIST=".githooks/identity-allowlist.txt"
MAX_REPORT=200

ALLOWLIST_EMAILS=""
ERROR_COUNT=0
REPORTED=0
QUIET=0

# Outputs of the fork-free helpers below.
TRIMMED=""
LOWER=""
IDENTITY_PROBLEM=""

die() {
	printf 'check-commit-identity: %s\n' "$1" >&2
	exit 2
}

# Sets TRIMMED to the argument with leading and trailing whitespace removed.
trim() {
	local s="${1-}"
	s="${s#"${s%%[![:space:]]*}"}"
	s="${s%"${s##*[![:space:]]}"}"
	TRIMMED="$s"
}

# Sets LOWER to the lowercased argument. bash 4+ does this without a fork.
tolower() {
	local s="${1-}"
	if [ "${BASH_VERSINFO[0]}" -ge 4 ]; then
		LOWER="${s,,}"
	else
		LOWER="$(printf '%s' "$s" | tr '[:upper:]' '[:lower:]')"
	fi
}

report_error() {
	local label="$1"
	local field="$2"
	local value="$3"
	local reason="$4"

	ERROR_COUNT=$((ERROR_COUNT + 1))

	if [ "$QUIET" -eq 1 ] || [ "$REPORTED" -ge "$MAX_REPORT" ]; then
		return 0
	fi

	REPORTED=$((REPORTED + 1))
	printf 'ERROR %s %s: %s -- %s\n' "$label" "$field" "$value" "$reason" >&2
	return 0
}

# Sets IDENTITY_PROBLEM to the problems with one identity, separated by "; ".
# Returns 1 when the identity is unacceptable, 0 when it is fine.
identity_problem() {
	local name
	local email
	local problems=""

	trim "${1-}"
	name="$TRIMMED"
	trim "${2-}"
	email="$TRIMMED"

	if [ -z "$name" ]; then
		problems="empty name"
	elif [ "${#name}" -lt 2 ]; then
		problems="one-character name"
	fi

	if [ -z "$email" ]; then
		IDENTITY_PROBLEM="${problems:+$problems; }empty email"
		return 1
	fi

	tolower "$email"
	local lower_email="$LOWER"

	# An allowlisted address is accepted as-is; the list exists for the rare
	# legitimate identity the structural rules would otherwise reject.
	if [ -n "$ALLOWLIST_EMAILS" ]; then
		case " $ALLOWLIST_EMAILS " in
			*" $lower_email "*)
				IDENTITY_PROBLEM=""
				return 0
				;;
		esac
	fi

	case "$email" in
		*@*) ;;
		*)
			IDENTITY_PROBLEM="${problems:+$problems; }email has no @"
			return 1
			;;
	esac

	local local_part="${email%@*}"
	local domain="${email##*@}"

	if [ -z "$local_part" ]; then
		problems="${problems:+$problems; }empty local part"
	fi

	if [ -z "$domain" ]; then
		IDENTITY_PROBLEM="${problems:+$problems; }empty domain"
		return 1
	fi

	# A dot anywhere after the first character means the domain is qualified:
	# "${domain#*.}" strips through the first dot and only differs if one
	# exists.
	if [ "$domain" = "${domain#*.}" ]; then
		problems="${problems:+$problems; }domain \"$domain\" has no dot"
	else
		local tld="${domain##*.}"
		case "$tld" in
			''|*[!A-Za-z]*)
				problems="${problems:+$problems; }top-level domain \"$tld\" is not letters only"
				;;
			*)
				if [ "${#tld}" -lt 2 ]; then
					problems="${problems:+$problems; }top-level domain \"$tld\" is under two letters"
				fi
				;;
		esac
	fi

	tolower "$domain"
	local lower_domain="$LOWER"
	local reserved=""

	case " $RESERVED_EXACT " in
		*" $lower_domain "*) reserved=1 ;;
	esac

	if [ -z "$reserved" ]; then
		local suffix
		for suffix in $RESERVED_SUFFIX; do # shellcheck disable=SC2086
			case "$lower_domain" in
				*"$suffix") reserved=1; break ;;
			esac
		done
	fi

	if [ -n "$reserved" ]; then
		problems="${problems:+$problems; }reserved domain \"$domain\""
	fi

	IDENTITY_PROBLEM="$problems"

	if [ -n "$problems" ]; then
		return 1
	fi
	return 0
}

check_identity() {
	local label="$1"
	local field="$2"
	local name="$3"
	local email="$4"

	if ! identity_problem "$name" "$email"; then
		report_error "$label" "$field" "$name <$email>" "$IDENTITY_PROBLEM"
	fi
}

# Validate every Co-authored-by trailer in a commit message.
check_message() {
	local label="$1"
	local message="${2-}"
	local line value name email

	# Fast path: the overwhelming majority of commits carry no trailer at all,
	# and a whole-message lowercase test avoids a per-line loop for them.
	if [ "${BASH_VERSINFO[0]}" -ge 4 ]; then
		case "${message,,}" in
			*co-authored-by:*) ;;
			*) return 0 ;;
		esac
	fi

	while IFS= read -r line; do
		# The commit-msg hook sees the message before cleanup, so comment
		# lines and the scissors marker are still present.
		case "$line" in
			''|\#*) continue ;;
		esac

		tolower "${line%%:*}"
		[ "$LOWER" = "co-authored-by" ] || continue

		trim "${line#*:}"
		value="$TRIMMED"

		case "$value" in
			*"<"*">"*)
				trim "${value%%<*}"
				name="$TRIMMED"
				email="${value#*<}"
				email="${email%%>*}"
				trim "$email"
				email="$TRIMMED"
				;;
			*)
				report_error "$label" "Co-authored-by" "$value" "not in 'Name <email>' form"
				continue
				;;
		esac

		check_identity "$label" "Co-authored-by" "$name" "$email"
	done <<< "$message"
}

# Validate every commit produced by `git log "$@"`.
check_log() {
	local record header body sha author_name author_email committer_name committer_email label

	# The trailing "|| [ -n \"$record\" ]" keeps the last record: git log emits
	# no delimiter after it, and a plain `read -d` would return non-zero at EOF
	# and drop it -- which silently skipped the only commit in a --last run.
	while IFS= read -r -d $'\x1e' record || [ -n "$record" ]; do
		[ -z "$record" ] && continue

		header="${record%%$'\x1d'*}"
		body="${record#*$'\x1d'}"

		IFS=$'\x1f' read -r sha author_name author_email committer_name committer_email <<< "$header"

		label="${sha:0:12}"

		check_identity "$label" "author" "$author_name" "$author_email"
		check_identity "$label" "committer" "$committer_name" "$committer_email"
		check_message "$label" "$body"
	done < <(git log --format='%x1e%H%x1f%an%x1f%ae%x1f%cn%x1f%ce%x1d%B' "$@" --)
}

check_range() {
	check_log "$1"
}

# Validate exactly the revisions listed in a file (one per line, "#" comments).
#
# CI uses this instead of a range: the repository's pack is ~40 GiB, so
# `fetch-depth: 0` never finishes in Actions. The pull request's own commits
# are enumerated through the REST API and checked by SHA, which needs no
# ancestry and cannot accidentally pull in already-merged history.
check_shas() {
	local file="$1"
	local line
	local -a revs=()

	[ -f "$file" ] || die "revision list not found: $file"

	while IFS= read -r line || [ -n "$line" ]; do
		trim "${line%%#*}"
		[ -z "$TRIMMED" ] && continue
		revs+=("$TRIMMED")
	done < "$file"

	if [ "${#revs[@]}" -eq 0 ]; then
		if [ "$QUIET" -eq 0 ]; then
			printf 'check-commit-identity: no revisions to check.\n'
		fi
		return 0
	fi

	check_log --no-walk "${revs[@]}"
}

check_commit_msg() {
	local file="$1"
	local ident name email message

	if [ ! -f "$file" ]; then
		die "commit message file not found: $file"
	fi

	# git var reflects GIT_AUTHOR_* / GIT_COMMITTER_* overrides, so this is the
	# identity that will actually be written -- not just the config default.
	ident="$(git var GIT_AUTHOR_IDENT 2>/dev/null)" || ident=""
	if [ -n "$ident" ]; then
		trim "${ident%% <*}"
		name="$TRIMMED"
		email="${ident##*<}"
		email="${email%%>*}"
		trim "$email"
		check_identity "pending commit" "author" "$name" "$TRIMMED"
	fi

	ident="$(git var GIT_COMMITTER_IDENT 2>/dev/null)" || ident=""
	if [ -n "$ident" ]; then
		trim "${ident%% <*}"
		name="$TRIMMED"
		email="${ident##*<}"
		email="${email%%>*}"
		trim "$email"
		check_identity "pending commit" "committer" "$name" "$TRIMMED"
	fi

	message="$(cat "$file")"
	check_message "pending commit" "$message"
}

load_allowlist() {
	local file="$1"
	local line

	[ -n "$file" ] || return 0
	[ -f "$file" ] || return 0

	while IFS= read -r line || [ -n "$line" ]; do
		trim "${line%%#*}"
		[ -z "$TRIMMED" ] && continue
		tolower "$TRIMMED"
		ALLOWLIST_EMAILS="$ALLOWLIST_EMAILS $LOWER"
	done < "$file"
}

print_summary() {
	if [ "$ERROR_COUNT" -eq 0 ]; then
		return 0
	fi

	if [ "$REPORTED" -lt "$ERROR_COUNT" ]; then
		printf '\n... %d more problem(s) not shown.\n' "$((ERROR_COUNT - REPORTED))" >&2
	fi

	cat >&2 <<'EOF'

Placeholder or unverifiable git identities are not allowed.

Why: GitHub matches a commit's author email to a GitHub account. A placeholder
such as "x <x@x>" credits an unrelated account as a contributor, and a squash
merge copies Co-authored-by trailers from the branch into the commit it writes
on the default branch, where the credit cannot be undone without rewriting
history.

Fix the identity:
  git config user.name  "Your Name"
  git config user.email "you@your-domain.com"

Then correct the commits that carry the placeholder:
  git commit --amend --reset-author --no-edit          # the last commit only
  git rebase -i --root --exec \
    'git commit --amend --reset-author --no-edit'      # every commit on the branch
  git push --force-with-lease                          # update the pull request

A Co-authored-by trailer must read "Co-authored-by: Name <email>", using an
address associated with that person's GitHub account -- or their GitHub
noreply address if they keep it private:
  Co-authored-by: Jane Doe <123456+jane@users.noreply.github.com>

See docs/developer/git-identity-hygiene.md.
EOF
}

selftest() {
	local fixtures=(
		'ok|NV Digital Solutions|vijay@nvdigitalsolutions.com'
		'ok|NV oOS Agent|developer@nvdigitalsolutions.com'
		'ok|Copilot|198982749+Copilot@users.noreply.github.com'
		'ok|github-actions[bot]|github-actions[bot]@users.noreply.github.com'
		'ok|dependabot[bot]|49699333+dependabot[bot]@users.noreply.github.com'
		'ok|GitHub|noreply@github.com'
		'ok|Cursor Agent|cursoragent@cursor.com'
		'ok|Claude|noreply@anthropic.com'
		'ok|Jane Doe|jane@sub.domain.co.uk'
		'fail|x|x@x'
		'fail|x|a@b.c'
		'fail|X|a@b.cd.e'
		'fail|User|user@example.com'
		'fail|User|user@sub.example.com'
		'fail|Tester|test@example.test'
		'fail|Root|root@localhost'
		'fail|User|user@invalid'
		'fail|User|user@box.localdomain'
		'fail|User|user@thing.example'
		'fail|x|dev@nvdigitalsolutions.com'
		'fail||someone@nvdigitalsolutions.com'
		'fail|No At|devnvdigitalsolutions.com'
		'fail|Empty Local|@nvdigitalsolutions.com'
	)

	local saved_allowlist="$ALLOWLIST_EMAILS"
	ALLOWLIST_EMAILS=""

	local total=0
	local failures=0
	local row expect name email problems status

	for row in "${fixtures[@]}"; do
		expect="${row%%|*}"
		name="${row#*|}"
		email="${name#*|}"
		name="${name%%|*}"

		total=$((total + 1))

		if identity_problem "$name" "$email"; then
			problems=""
		else
			problems="$IDENTITY_PROBLEM"
		fi

		if { [ "$expect" = "ok" ] && [ -z "$problems" ]; } \
			|| { [ "$expect" = "fail" ] && [ -n "$problems" ]; }; then
			status="PASS"
		else
			status="FAIL"
			failures=$((failures + 1))
		fi

		printf '%s  %-4s %s <%s>%s\n' "$status" "$expect" "$name" "$email" "${problems:+ -- $problems}"
	done

	ALLOWLIST_EMAILS="$saved_allowlist"

	printf '\nselftest: %d/%d passed\n' "$((total - failures))" "$total"

	if [ "$failures" -gt 0 ]; then
		return 1
	fi
	return 0
}

usage() {
	cat <<'EOF'
Usage: bin/check-commit-identity.sh [options]

  --commit-msg <file>   validate a commit message file (git commit-msg hook)
  --range <rev>         validate every commit in <rev> (e.g. origin/main..HEAD)
  --shas <file>         validate exactly the revisions listed in <file>
  --all                 validate every commit reachable from HEAD
  --last                validate HEAD only (default)
  --selftest            run the fixture table; no repository required
  --allowlist <file>    extra accepted emails (default .githooks/identity-allowlist.txt)
  --quiet               count problems without printing each one
  -h, --help            show this help

Exit codes: 0 clean, 1 identity problems, 2 usage or internal error.
EOF
}

main() {
	local mode=""
	local msg_file=""
	local range=""
	local sha_file=""
	local allowlist=""

	while [ $# -gt 0 ]; do
		case "$1" in
			--commit-msg)
				[ $# -ge 2 ] || die "--commit-msg needs a file argument"
				mode="commit-msg"
				msg_file="$2"
				shift 2
				;;
			--range)
				[ $# -ge 2 ] || die "--range needs a revision argument"
				mode="range"
				range="$2"
				shift 2
				;;
			--shas)
				[ $# -ge 2 ] || die "--shas needs a file argument"
				mode="shas"
				sha_file="$2"
				shift 2
				;;
			--all)
				mode="range"
				range="HEAD"
				shift
				;;
			--last)
				mode="range"
				range="HEAD^!"
				shift
				;;
			--selftest)
				mode="selftest"
				shift
				;;
			--allowlist)
				[ $# -ge 2 ] || die "--allowlist needs a file argument"
				allowlist="$2"
				shift 2
				;;
			--quiet)
				QUIET=1
				shift
				;;
			-h|--help)
				usage
				return 0
				;;
			*)
				die "unknown argument: $1 (see --help)"
				;;
		esac
	done

	if [ "$mode" = "selftest" ]; then
		selftest
		return $?
	fi

	if [ -z "$mode" ]; then
		mode="range"
		range="HEAD^!"
	fi

	# Resolve the repository root so the default allowlist is found from any
	# subdirectory (and from a linked worktree, where .git is a file).
	local root
	root="$(git rev-parse --show-toplevel 2>/dev/null)" || die "not inside a git work tree"

	if [ -z "$allowlist" ]; then
		allowlist="$root/$DEFAULT_ALLOWLIST"
	fi
	load_allowlist "$allowlist"

	case "$mode" in
		commit-msg)
			check_commit_msg "$msg_file"
			;;
		range)
			check_range "$range"
			;;
		shas)
			check_shas "$sha_file"
			;;
		*)
			die "unhandled mode: $mode"
			;;
	esac

	if [ "$ERROR_COUNT" -gt 0 ]; then
		print_summary
		return 1
	fi

	if [ "$QUIET" -eq 0 ]; then
		printf 'check-commit-identity: no placeholder identities found.\n'
	fi
	return 0
}

main "$@"
