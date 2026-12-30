# lib/core/ — nvoos/core (framework-agnostic engine)

MIT-licensed Composer package — the platform-neutral agentic loop, tool registry,
provider routing, skills, workflows and SSE. PHP 8.2+, zero runtime dependencies.

## Read first

- `lib/core/README.md` — layers, counts, public surface, conventions (authoritative map).
- `.context/oos-engine.md` — OOS engine wiring in the plugin; `.context/polyglot-boundary.md`
  — why core stays PHP and how other languages join as clients/gateways/sidecars.
- Each layer's own `README.md` under `src/{Domain,Application,Infrastructure,Tool,Support}/`.

## Boundaries

- **No WordPress symbols under `src/`** — enforced by `bin/check-domain-purity.php`.
- Domain owns the interfaces; Application orchestrates; Infrastructure implements; Tool adapts.
- Constructor injection only — no service locators, no globals, no static registries.
- `execute()` returns the canonical envelope; typed tools extend `AbstractResultTool` and
  return a `ToolResult` (see README → Typed Tool Results).
- Mirror `nvoos-core` is force-pushed from a `git subtree split` — never cross-reference
  mirror SHAs across the two repositories.

## Commands (from `lib/core/`)

- `composer lint` — PHPStan · `composer test` — PHPUnit · `composer ci` — both.
