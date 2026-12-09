#!/usr/bin/env bash
#
# Run every check that does not need a Frappe bench.
#
# SPDX-FileCopyrightText: 2026 NV Digital Solutions
# SPDX-License-Identifier: LicenseRef-Proprietary

set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"

echo "== licence boundary =="
bash scripts/check-licence.sh

echo
echo "== python compile =="
python -m compileall -q nvoos_bridge

echo
echo "== python tests =="
python -m unittest discover -s tests -q

echo
echo "== fixture contracts =="
node fixtures/nvoos-fixture/contract-check.mjs

if [ -d frontend/node_modules ]; then
	echo
	echo "== frontend unit =="
	(cd frontend && npm test --silent)

	echo
	echo "== frontend build =="
	(cd frontend && npm run build)

	echo
	echo "== frontend e2e =="
	(cd frontend && npm run test:e2e)
else
	echo
	echo "frontend/node_modules absent — run 'npm ci' in frontend/ to include the UI lane."
fi

echo
echo "PASS — all available checks are green."
