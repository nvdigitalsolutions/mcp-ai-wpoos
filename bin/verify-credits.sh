#!/usr/bin/env bash
# verify-credits.sh
#
# Compatibility wrapper for the scope-aware Node verifier.
#
# The original shell implementation only scanned four manifests. The Node
# verifier walks every shipped surface declared in credits.scope.json:
# Composer locks/manifests, npm manifests, the generated Pro vendor manifest,
# Python requirements/pyproject files, and explicit pointers for very large
# lockfiles (Laravel, Rust).
#
# Usage:
#   bin/verify-credits.sh            # strict — exits non-zero on gaps
#   bin/verify-credits.sh --warn     # warning-only mode (always exit 0)
#   bin/verify-credits.sh --versions # also verify locked/declared versions
#   bin/verify-credits.sh --verbose  # per-section inventory + exclusions
#   bin/verify-credits.sh --json     # machine-readable report
#
# Scope:
#   See credits.scope.json. Development-only and generated surfaces are
#   listed under `exclude` so omissions stay intentional and reviewable.

set -u

ROOT="$(cd "$(dirname "$0")/.." && pwd)"

if ! command -v node >/dev/null 2>&1; then
  echo "FATAL: Node.js 20+ is required to verify CREDITS.md." >&2
  exit 2
fi

exec node "$ROOT/bin/verify-credits.mjs" "$@"
