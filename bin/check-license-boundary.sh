#!/usr/bin/env bash
#
# check-license-boundary.sh — fail the build if the licence boundary between
# the GPL base, the MIT engine, and the proprietary addons has been breached.
#
# The repo is a single tree holding four differently-licensed products:
#
#   includes/              GPL-3.0-or-later   (base plugin, ships to WP.org)
#   lib/core/src/          MIT                (nvoos/core Composer package)
#   lib/laravel-adapter/   Proprietary        (commercial Laravel runtime)
#   addons/pro/includes/   Proprietary        (commercial addon)
#   addons/canvas/         Proprietary        (commercial addon)
#   addons/nvoos-wifi/     Proprietary        (commercial addon)
#   docker/laravel/        Commercial         (the Laravel admin, Proposal 149)
#
# A repo is not a licence unit — a distributed artefact is. This script asserts
# both layers: that each source tree declares the right licence in its file
# headers, AND that the packaging rules keep the trees in separate artefacts.
#
# Direction is checked, not just crossing: MIT may be consumed by GPL and by
# proprietary code, but neither may flow back into lib/core, and an MIT header
# inside a proprietary tree is a relicensing bug even though it is not a
# GPL violation.
#
# Usage:  bin/check-license-boundary.sh
# Exit:   0 = boundary intact, 1 = violation(s) found
#
# @package WP_MCP_AI
# SPDX-License-Identifier: GPL-3.0-or-later

set -uo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT_DIR" || exit 1

FAILED=0

pass() { echo "  ✅ $1"; }
fail() { echo "  ❌ $1"; FAILED=1; }

# Print the first few offending files so the failure is actionable.
show_offenders() {
	local list="$1"
	local count
	count=$(echo "$list" | grep -c . || true)
	echo "     $count file(s), first 10:"
	echo "$list" | head -10 | sed 's/^/       - /'
}

echo "Licence boundary check"
echo "======================"

# ---------------------------------------------------------------------------
# 1. Packaging rules: proprietary trees must not leak into source archives.
# ---------------------------------------------------------------------------
echo
echo "Packaging rules"

if grep -qE '^/?addons/?[[:space:]]*$' .distignore 2>/dev/null; then
	pass ".distignore excludes addons/ from the base plugin ZIP"
else
	fail ".distignore no longer excludes addons/ — base ZIP may ship proprietary code"
fi

for tree in "addons/pro/" "addons/canvas/" "lib/laravel-adapter/" "addons/nvoos-wifi/"; do
	if grep -qE "^${tree//\//\\/}[[:space:]]+export-ignore" .gitattributes 2>/dev/null; then
		pass ".gitattributes export-ignores ${tree} (git archive / GitHub source ZIP)"
	else
		fail ".gitattributes does not export-ignore ${tree} — proprietary source leaks into release source ZIPs"
	fi
done

# ---------------------------------------------------------------------------
# 2. File headers: no tree may declare a licence it is not licensed under.
# ---------------------------------------------------------------------------
echo
echo "File header declarations"

# Third-party trees vendored into a package carry their OWN licences (MIT, Apache,
# BSD…). They are gitignored, so CI never sees them, but a developer with a
# composer install would otherwise get a red gate for a dependency's MIT header.
# A gate that fires on a dependency is a gate people learn to ignore, which costs
# more than the check is worth — prune these directories from every header scan.
PRUNE_DIRS=( --exclude-dir=vendor --exclude-dir=node_modules )

check_tree() {
	local tree="$1" bad_pattern="$2" label="$3"
	[ -d "$tree" ] || { pass "$tree absent, skipped"; return; }

	# Two declaration forms carry equal weight: the WPCS-style `@license` tag
	# and the SPDX `SPDX-License-Identifier` tag that REUSE.toml and the docs
	# contract treat as authoritative. Scanning only `@license` let 19 files in
	# addons/pro/includes declare GPL in SPDX while passing this gate.
	local offenders
	offenders=$(
		{
			grep -rlE "${PRUNE_DIRS[@]}" "@license.*${bad_pattern}" --include="*.php" "$tree" 2>/dev/null || true
			grep -rlE "${PRUNE_DIRS[@]}" "SPDX-License-Identifier:.*${bad_pattern}" --include="*.php" "$tree" 2>/dev/null || true
		} | sort -u
	)

	if [ -z "$offenders" ]; then
		pass "$tree — no files declare ${label}"
	else
		fail "$tree contains files declaring ${label}"
		show_offenders "$offenders"
	fi
}

# require_dir — the tree must EXIST. Unlike check_tree/require_tree, absence is
# a failure, not a skip.
#
# A gate that reports "absent, skipped" cannot tell "not created yet" from
# "deleted by a bad merge", and both read as a green tick. Roots declared with
# this helper are part of the repository contract, so their disappearance is a
# boundary breach (Proposal 171 D2: opt-in per root, not a repo-wide change).
require_dir() {
	local tree="$1" label="$2"
	if [ -d "$tree" ]; then
		pass "$tree — present (${label})"
	else
		fail "$tree — required tree is missing (${label})"
	fi
}

# require_nonempty — a present but EMPTY tree proves nothing: every header rule
# below passes vacuously when there are no files to inspect.
require_nonempty() {
	local tree="$1"
	[ -d "$tree" ] || return

	local count
	count=$(find "$tree" -name "*.php" -type f | wc -l | tr -d ' ')

	if [ "$count" -gt 0 ]; then
		pass "$tree — ${count} PHP file(s)"
	else
		fail "$tree — contains no PHP files (an empty tree proves nothing)"
	fi
}

# lib/core is MIT (see lib/core/composer.json + lib/core/LICENSE).
check_tree "lib/core/src" "GPL" "GPL (package is MIT)"

# The base plugin is GPL-3.0-or-later.
check_tree "includes" "Proprietary" "Proprietary (package is GPL)"

# The commercial addons are proprietary.
check_tree "addons/pro/includes" "GPL" "GPL (package is Proprietary)"
check_tree "addons/canvas" "GPL" "GPL (package is Proprietary)"
check_tree "addons/nvoos-wifi" "GPL" "GPL (package is Proprietary)"

# The Laravel adapter is commercial (Proposal 149 D-1). It consumes the MIT
# engine and the proprietary database kernel, but its own files must not
# declare MIT or GPL.
check_tree "lib/laravel-adapter" "GPL" "GPL (package is Proprietary)"
check_tree "lib/laravel-adapter" "MIT" "MIT (package is Proprietary)"

# Direction matters as much as crossing. A permissive header inside a
# proprietary tree is how a relicensing mistake ships quietly: MIT code may be
# consumed by GPL and by proprietary code, but a proprietary file must not
# grant MIT rights. The GPL-versus-Proprietary rule above would not catch a
# mechanical copy of an MIT file into addons/pro.
check_tree "addons/pro/includes" "MIT" "MIT (package is Proprietary)"
check_tree "addons/canvas" "MIT" "MIT (package is Proprietary)"
check_tree "addons/nvoos-wifi" "MIT" "MIT (package is Proprietary)"

# The database kernel is part of the Pro product (Proposal 167): proprietary,
# not the MIT shared kernel it was originally scaffolded as.
check_tree "addons/pro/lib/database" "GPL" "GPL (package is Proprietary)"
check_tree "addons/pro/lib/database" "MIT" "MIT (package is Proprietary)"

# The engine must positively declare MIT, not merely avoid declaring GPL.
require_tree() {
	local tree="$1" want_pattern="$2" label="$3"
	[ -d "$tree" ] || { pass "$tree absent, skipped"; return; }

	# Either declaration form satisfies the requirement, matching check_tree.
	local with_tag offenders
	with_tag=$(
		{
			grep -rlE "${PRUNE_DIRS[@]}" "@license.*${want_pattern}" --include="*.php" "$tree" 2>/dev/null || true
			grep -rlE "${PRUNE_DIRS[@]}" "SPDX-License-Identifier:.*${want_pattern}" --include="*.php" "$tree" 2>/dev/null || true
		} | sort -u
	)

	offenders=$(
		comm -23 \
			<(
				find "$tree" -type d \( -name vendor -o -name node_modules \) -prune -o \
					-name "*.php" -type f -print 2>/dev/null | sort
			) \
			<(printf '%s\n' "$with_tag" | grep -v '^$' | sort)
	)

	if [ -z "$offenders" ]; then
		pass "$tree — every file declares ${label}"
	else
		fail "$tree contains files NOT declaring ${label}"
		show_offenders "$offenders"
	fi
}

# check_single_spdx — no file may carry more than one SPDX licence tag.
#
# REUSE reads multiple `SPDX-License-Identifier` tags as a conjunction, not a
# choice: a file tagged both LicenseRef-Proprietary and GPL-3.0-or-later grants
# GPL rights a proprietary tree does not intend. The old header normaliser
# appended a tag without removing the existing one and then skipped the file
# forever, so the defect was invisible to a gate that only read `@license`.
check_single_spdx() {
	local tree="$1"
	[ -d "$tree" ] || { pass "$tree absent, skipped"; return; }

	# One grep pass: `-c` emits `path:count`, and `$NF` stays the count even if a
	# path contains a colon, so the trailing `:N` is all that needs stripping.
	local offenders
	offenders=$(
		grep -rcE "${PRUNE_DIRS[@]}" "SPDX-License-Identifier:[[:space:]]*[^[:space:]]" \
			--include="*.php" "$tree" 2>/dev/null \
			| awk -F: '$NF+0 > 1 { sub(/:[0-9]+$/, ""); print }'
	)

	if [ -z "$offenders" ]; then
		pass "$tree — every file declares at most one SPDX licence"
	else
		fail "$tree contains files declaring more than one SPDX licence (a conjunction, not a choice)"
		show_offenders "$offenders"
	fi
}

require_tree "lib/core/src" "MIT" "MIT (package is MIT)"

# ---------------------------------------------------------------------------
# 2c. The shared form-ingress core (Proposal 171) is MIT — and REQUIRED.
#
# It is consumed by BOTH a GPL artefact (plugins/nvoos-forge-bridge) and a
# proprietary one (addons/nvoos-astro-bridge), which is only lawful because MIT
# flows one way. Neither consumer may contribute code back into this tree.
# ---------------------------------------------------------------------------
require_dir "lib/forms-core/src" "MIT (package is MIT)"
require_nonempty "lib/forms-core/src"

check_tree "lib/forms-core/src" "GPL" "GPL (package is MIT)"
check_tree "lib/forms-core/src" "Proprietary" "Proprietary (package is MIT)"
require_tree "lib/forms-core/src" "MIT" "MIT (package is MIT)"

# Reverse assertion (Proposal 171 Phase 0.2). MIT flows INTO a GPL artefact and
# into a proprietary one; it must never flow back out. If a copy of a
# forms-core class acquires an MIT header inside either consumer, the shared
# core has silently forked and the two copies may diverge without the oracle
# noticing. Neither consumer may declare MIT for first-party code.
check_tree "plugins/nvoos-forge-bridge" "MIT" "MIT (package is GPL)"
check_tree "addons/nvoos-astro-bridge/includes" "MIT" "MIT (package is Proprietary)"

# A stale second tag is how a GPL grant survives inside a proprietary tree.
# Assert one tag per file across every tree the licence map covers.
for tree in "includes" "lib/core/src" "addons/pro/includes" "addons/pro/lib/database" "addons/canvas" "lib/forms-core/src" "lib/laravel-adapter"; do
	check_single_spdx "$tree"
done

# ---------------------------------------------------------------------------
# 2b. The Laravel admin application is COMMERCIAL (Proposal 149 D-1).
#
# It may consume the MIT engine (lib/core), the proprietary Laravel adapter
# (lib/laravel-adapter) and the proprietary database kernel, and nothing GPL.
# MIT flows into a commercial product freely; GPL does not. A single
# import from includes/ would relicense the whole admin, so the boundary is
# asserted before the first admin page is written.
# ---------------------------------------------------------------------------
check_tree "docker/laravel/app-skeleton/app"      "GPL" "GPL (package is Commercial)"
check_tree "docker/laravel/app-skeleton/config"   "GPL" "GPL (package is Commercial)"
check_tree "docker/laravel/app-skeleton/database" "GPL" "GPL (package is Commercial)"
check_tree "docker/laravel/app-skeleton/tests"    "GPL" "GPL (package is Commercial)"

# Headers alone do not prove separation — the app could call into the plugin
# while carrying no GPL header at all. Flag CODE coupling only. Two things in
# the app legitimately mention WordPress and must NOT trip this:
#
#   * docblocks that cite the WordPress class being ported ("Port of
#     `WP_MCP_AI_REST_Okf`"), which are the provenance record for the port; and
#   * `_wp_mcp_ai_*` meta-key STRINGS, which must match WordPress so an
#     exported assistant bundle round-trips between runtimes.
#
# Both are documentation/data, not linkage. The pattern therefore anchors on
# the keywords that only appear in real references.
check_no_wp_coupling() {
	local tree="$1"
	[ -d "$tree" ] || { pass "$tree absent, skipped"; return; }

	local offenders
	offenders=$(grep -rnE \
		'(new|extends|implements|instanceof|class_exists|function_exists|interface_exists)[[:space:]]+\\?(WP_MCP_AI_|wp_mcp_ai_)|(require|include)(_once)?[^;]*includes/' \
		--include="*.php" "$tree/app" "$tree/config" "$tree/database" 2>/dev/null \
		| cut -d: -f1 | sort -u || true)

	if [ -z "$offenders" ]; then
		pass "$tree — no code coupling to the GPL plugin"
	else
		fail "$tree couples to the GPL plugin (licence boundary breach)"
		show_offenders "$offenders"
	fi
}
check_no_wp_coupling "docker/laravel/app-skeleton"

# ---------------------------------------------------------------------------
# 2d. The published npm packages (Proposal 174) are MIT by manifest.
#
# `check_tree` above greps PHP only, so pointing it at packages/ would pass
# VACUOUSLY — a tree with no matching files reports "no files declare X", which
# reads as green. The helpers below scan the JS/TS header form instead
# (`SPDX-License-Identifier:`, REUSE 3.3 / Proposal 166 P8), so the assertion is
# real. Directionality is the point: MIT flows into a consumer, never back out.
#
# packages/nvoos-mcp-bridge is the one lawful GPL tree here: its bin/ is
# byte-synced from bin/mcp-bridge.js (scope ts:bin, GPL-3.0-or-later) by
# sync-from-bin.js, so the copy inherits GPL. Proposal 174 L-2 records why that
# is deliberate; the positive assertion below stops a well-meant "consistency"
# fix from relicensing it.
# ---------------------------------------------------------------------------
require_dir "packages" "MIT by manifest (.github/docs-scopes.json ts:packages)"

require_nonempty_js() {
	local tree="$1"
	[ -d "$tree" ] || return

	local count
	count=$(find "$tree" -type f \
		\( -name "*.js" -o -name "*.ts" -o -name "*.mjs" -o -name "*.cjs" \) \
		-not -path "*/node_modules/*" -not -path "*/dist/*" | wc -l | tr -d ' ')

	if [ "$count" -gt 0 ]; then
		pass "$tree — ${count} JS/TS file(s)"
	else
		fail "$tree — contains no JS/TS files (an empty tree proves nothing)"
	fi
}

check_spdx_tree() {
	local tree="$1" bad_pattern="$2" label="$3" exclude_regex="${4:-}"
	[ -d "$tree" ] || { pass "$tree absent, skipped"; return; }

	local offenders
	offenders=$(grep -rlE \
		--include="*.js" --include="*.ts" --include="*.mjs" --include="*.cjs" \
		--include="*.py" \
		--exclude-dir=node_modules --exclude-dir=dist --exclude-dir=__pycache__ \
		"SPDX-License-Identifier:[[:space:]]*.*${bad_pattern}" "$tree" 2>/dev/null || true)

	if [ -n "$exclude_regex" ] && [ -n "$offenders" ]; then
		offenders=$(printf '%s\n' "$offenders" | grep -vE "$exclude_regex" || true)
	fi

	if [ -z "$offenders" ]; then
		pass "$tree — no files declare ${label}"
	else
		fail "$tree contains files declaring ${label}"
		show_offenders "$offenders"
	fi
}

require_spdx_in() {
	local tree="$1" want="$2" label="$3"
	[ -d "$tree" ] || { pass "$tree absent, skipped"; return; }

	local found
	found=$(grep -rlE \
		--include="*.js" --include="*.ts" --include="*.mjs" --include="*.cjs" \
		--include="*.py" \
		--exclude-dir=node_modules --exclude-dir=dist --exclude-dir=__pycache__ \
		"SPDX-License-Identifier:[[:space:]]*${want}" "$tree" 2>/dev/null | head -1 || true)

	if [ -n "$found" ]; then
		pass "$tree — declares ${label}"
	else
		fail "$tree — no file declares ${label} (relicensed? see Proposal 174 L-2)"
	fi
}

require_nonempty_js "packages"

# No proprietary code in a published npm package, ever.
check_spdx_tree "packages" "Proprietary" "Proprietary (packages/ is MIT or GPL)"

# GPL only where derived from GPL.
check_spdx_tree "packages" "GPL" "GPL (packages/ is MIT)" "^packages/nvoos-mcp-bridge/"
require_spdx_in "packages/nvoos-mcp-bridge" "GPL-3.0-or-later" "GPL-3.0-or-later (byte-synced from bin/)"

# ---------------------------------------------------------------------------
# 3. Every source file must declare a licence at all.
# ---------------------------------------------------------------------------
echo
echo "Licence presence"

missing_tree() {
	local tree="$1" label="$2"
	[ -d "$tree" ] || return

	local missing
	missing=$(comm -23 \
		<(find "$tree" -name "*.php" -type f | sort) \
		<(grep -rl "@license" --include="*.php" "$tree" 2>/dev/null | sort) 2>/dev/null || true)

	local count
	count=$(echo -n "$missing" | grep -c . || true)

	if [ "$count" -eq 0 ]; then
		pass "$tree — every file declares a licence"
	else
		fail "$tree — $count file(s) declare no @license (${label})"
		show_offenders "$missing"
	fi
}

missing_tree "lib/core/src" "run bin/add-spdx-headers.php --apply"
missing_tree "lib/forms-core/src" "run bin/add-spdx-headers.php --apply"
missing_tree "includes" "run bin/add-spdx-headers.php --apply"
missing_tree "addons/pro/includes" "run bin/add-spdx-headers.php --apply"
missing_tree "addons/canvas" "run bin/add-spdx-headers.php --apply"

# ---------------------------------------------------------------------------
# 4. Cross-language documentation contract (Proposal 166, Phase P8).
#
# The PHP checks above are tree-wide. This gate applies the same rule to every
# first-party TS/JS/Astro/Rust file, using .github/docs-scopes.json and the
# recorded budget. A new file with no SPDX, or any licence that disagrees with
# its manifest, fails here.
#
# On a clean CI checkout, run without flags. Locally, with work in progress,
# set NVOOS_DOCS_ALLOW_DIRTY=1 so uncommitted files are included rather than
# skipped (otherwise the budget sees a partial tree).
# ---------------------------------------------------------------------------
echo
echo "Cross-language documentation contract"

if command -v php >/dev/null 2>&1; then
	if [ "${NVOOS_DOCS_ALLOW_DIRTY:-0}" = "1" ]; then
		if php bin/check-file-docs.php --strict --allow-dirty; then
			pass "TS/JS/Astro/Rust — every in-scope file declares its manifest licence"
		else
			fail "TS/JS/Astro/Rust — documentation contract violated (Proposal 166)"
		fi
	else
		if php bin/check-file-docs.php --strict; then
			pass "TS/JS/Astro/Rust — every in-scope file declares its manifest licence"
		else
			fail "TS/JS/Astro/Rust — documentation contract violated (Proposal 166)"
		fi
	fi
else
	fail "php is not available — cannot run the cross-language contract gate"
fi

# ---------------------------------------------------------------------------
echo
if [ "$FAILED" -ne 0 ]; then
	echo "❌ Licence boundary VIOLATED — see failures above."
	exit 1
fi

echo "✅ Licence boundary intact."
exit 0
