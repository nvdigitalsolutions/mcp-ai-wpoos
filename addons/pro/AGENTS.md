# addons/pro/ — Pro add-on (commercial)

Premium toolkits, Pro REST controllers, per-toolkit MCP servers, Pro SPA surfaces.

## Read first (when editing here)

- `.context/security-checklist.md` (always).
- `.context/pro-vs-base.md` before deciding where code belongs; `.context/polyglot-boundary.md`
  for licence tiers (Base GPL / Pro proprietary / CG Pro); `.context/settings-storage.md` for
  options/tables.
- The `README.md` inside each `addons/pro/includes/<toolkit>/` — it states purpose, public
  surface, neighbours and sibling context files. Gate: `composer run docs:check-folder-readmes`.
- Per-toolkit hardening audit loop: skill `mcp-ai-wpoos-toolkit-audit`.

## Boundaries

- **Proprietary** — see `addons/pro/README.md` and `LICENSING.md`. Never move Pro code into the
  GPL base tree.
- Guard Pro-only code so the base plugin still boots:
  `if ( ! defined( 'WP_MCP_AI_BASE_VERSION' ) || ! WP_MCP_AI_BASE_VERSION ) { … }`.
- PHP 8.2+ (enums, readonly properties, named arguments allowed).
- Pro tools live in `addons/pro/includes/tools/<toolkit>/`; one toolkit = one folder = one
  MCP server surface.
- Canonical return envelope + two-gate sanitisation still apply (`CLAUDE.md`).

## Commands

- Tests: `bash bin/run-tests-docker.sh tests/…` (see `CLAUDE.md` → Build & Test Commands).
- PHPCS: `composer run lint`.
