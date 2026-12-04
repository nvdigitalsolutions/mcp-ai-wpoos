#!/usr/bin/env bash
#
# Local licence gate for the proprietary Frappe bridge.
#
# The repository-wide bin/check-license-boundary.sh does not scan examples/,
# so this script is the author-owned control (Proposal 187 §6.3).
#
# SPDX-FileCopyrightText: 2026 NV Digital Solutions
# SPDX-License-Identifier: LicenseRef-Proprietary

set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"

FAILED=0
pass() { printf '  [ok]   %s\n' "$1"; }
fail() { printf '  [FAIL] %s\n' "$1"; FAILED=1; }

echo "Frappe bridge licence check"
echo "==========================="

# 1. Required licence artefacts.
for f in LICENSE.txt LICENSES/LicenseRef-Proprietary.txt .reuse/dep5 NOTICE.md README.md pyproject.toml; do
	if [ -f "$f" ]; then
		pass "$f present"
	else
		fail "$f missing"
	fi
done

# 2. Human and REUSE texts agree on the identifier.
if grep -q 'Valid-License-Identifier: LicenseRef-Proprietary' LICENSE.txt 2>/dev/null; then
	pass "LICENSE.txt declares LicenseRef-Proprietary"
else
	fail "LICENSE.txt does not declare LicenseRef-Proprietary"
fi

if grep -q 'Valid-License-Identifier: LicenseRef-Proprietary' LICENSES/LicenseRef-Proprietary.txt 2>/dev/null; then
	pass "LICENSES/LicenseRef-Proprietary.txt declares the identifier"
else
	fail "LICENSES/LicenseRef-Proprietary.txt does not declare the identifier"
fi

# 3. PEP 639 metadata.
if grep -q '^license = "LicenseRef-Proprietary"' pyproject.toml 2>/dev/null; then
	pass "pyproject.toml license expression"
else
	fail "pyproject.toml license expression missing"
fi

if grep -q '^license-files = ' pyproject.toml 2>/dev/null; then
	pass "pyproject.toml license-files"
else
	fail "pyproject.toml license-files missing"
fi

if grep -q 'flit_core >=3\.11' pyproject.toml 2>/dev/null; then
	pass "flit_core >= 3.11 (PEP 639 support)"
else
	fail "flit_core >= 3.11 is required for a string license and license-files"
fi

# 4. Frontend manifest, when it exists.
if [ -f frontend/package.json ]; then
	if grep -q '"license": "UNLICENSED"' frontend/package.json; then
		pass "frontend/package.json is UNLICENSED"
	else
		fail 'frontend/package.json must declare "license": "UNLICENSED"'
	fi
fi

# 5. No foreign SPDX identifiers in first-party source.
#    DEP-5 covers files without headers; a foreign identifier is still a bug.
SRC_DIRS=""
for dir in nvoos_bridge fixtures scripts frontend; do
	if [ -d "$dir" ]; then
		SRC_DIRS="$SRC_DIRS $dir"
	fi
done

if [ -n "$SRC_DIRS" ]; then
	FOREIGN=$(grep -rIlE 'SPDX-License-Identifier:[[:space:]]*(GPL|MIT|Apache|BSD|ISC|MPL)' \
		--include='*.py' --include='*.ts' --include='*.tsx' --include='*.js' --include='*.jsx' --include='*.mjs' --include='*.sh' \
		--exclude-dir=node_modules --exclude-dir=dist --exclude-dir=public \
		--exclude-dir=test-results --exclude-dir=playwright-report --exclude-dir=blob-report \
		$SRC_DIRS 2>/dev/null || true)
	if [ -z "$FOREIGN" ]; then
		pass "no foreign SPDX identifiers in bridge source"
	else
		fail "foreign SPDX identifiers in bridge source:"
		printf '%s\n' "$FOREIGN" | sed 's/^/         /'
	fi

	BAD=""
	while IFS= read -r -d '' f; do
		if grep -q 'SPDX-License-Identifier:' "$f"; then
			if ! grep -q 'LicenseRef-Proprietary' "$f"; then
				BAD="$BAD"$'\n'"$f"
			fi
		fi
	done < <(find $SRC_DIRS -type f \
		\( -name '*.py' -o -name '*.ts' -o -name '*.tsx' -o -name '*.js' -o -name '*.jsx' -o -name '*.mjs' -o -name '*.sh' \) \
		-not -path '*/node_modules/*' -not -path '*/dist/*' -not -path '*/public/*' \
		-not -path '*/test-results/*' -not -path '*/playwright-report/*' -not -path '*/blob-report/*' \
		-print0 2>/dev/null)
	if [ -z "$BAD" ]; then
		pass "every present SPDX header is LicenseRef-Proprietary"
	else
		fail "SPDX headers without LicenseRef-Proprietary:"
		printf '%s\n' "$BAD" | sed '/^$/d; s/^/         /'
	fi
else
	pass "no first-party source tree yet (header rules apply from M1)"
fi

# 6. NOTICE must retain the third-party list.
if grep -q 'Frappe Framework' NOTICE.md 2>/dev/null && grep -q 'MIT' NOTICE.md 2>/dev/null; then
	pass "NOTICE.md lists third-party licences"
else
	fail "NOTICE.md must list third-party licences (Frappe MIT, React MIT, kit MIT)"
fi

echo
if [ "$FAILED" -eq 0 ]; then
	echo "PASS — proprietary boundary intact."
else
	echo "FAIL — see items above."
fi
exit "$FAILED"
