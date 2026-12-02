# Polyglot boundary

**Load when:** adding a non-PHP surface (client, gateway, tool pack, sidecar), touching
`lib/core`'s dependency surface, adding an npm or PyPI package, or deciding which licence
a new tree carries.

## The decision

**The core stays PHP.** Proposal 174 answered "should we build a Python/TypeScript adapter for
`lib/core`, or convert the core?" with **neither**. A non-PHP language can only ever be a
*client*, a *gateway*, or a *sidecar* — because a hexagonal adapter is an **in-process PHP
implementation**. A Python class cannot implement a PHP interface.

What crosses the language boundary is the **MCP wire**, and what is shared is **data, not code**:
conformance vectors, JSON schemas, and the protocol itself.

| Role | What it does | Example |
|---|---|---|
| **Client** | Calls an MCP server | `packages/nvoos-mcp-client`, `packages/nvoos-mcp-client-py` |
| **Gateway** | Re-publishes an upstream catalogue | `addons/mcp-gateway`, `addons/mcp-wordpress-gateway` |
| **Tool pack** | *Authors* its own tools, no upstream | `addons/nvoos-mcp-tool-pack` |
| **Sidecar** | Runs a workload the host cannot | `addons/media-worker`, `examples/nvoos-dictate` |

## The three licence tiers

The tier decides the licence; the licence never decides the tier.

| Tier | Licence | Trees |
|---|---|---|
| **Shared kernel** | **MIT** | `lib/core`, `lib/forms-core`, `lib/craft-adapter`, `packages/*` (22 of 23), `addons/nvoos-astro-bridge/src/`, `addons/nvoos-mcp-tool-pack/` |
| **Distribution channel** | **GPL-3.0-or-later** | `includes/`, `lib/wordpress-adapter`, `bin/`, `packages/nvoos-mcp-bridge` |
| **Sold product** | **Proprietary** | `addons/pro`, `addons/canvas`, `lib/laravel-adapter`, `docker/laravel`, `examples/nvoos-dictate`, `addons/nvoos-astro-bridge` (PHP) |

Two rules that get people into trouble:

1. **A copy inherits its source's licence.** `packages/nvoos-mcp-bridge/bin/` is byte-identical to
   the GPL `bin/mcp-bridge.js`, so it is GPL. Relicensing it to MIT is a violation, not a tidy-up,
   and the gate asserts the GPL *positively* so the "fix" fails the build.
2. **Moving content is a relicensing act**, and only first-party code can move. Record every move
   in [`docs/developer/licence-transitions.md`](../docs/developer/licence-transitions.md).

## The conformance-vector workflow

A second implementation of a protocol client is only useful if it is a **re-derivation**, not a
translation. So the contract lives in data:

```
packages/nvoos-mcp-client/conformance/wire.json      <- the contract, one home
        |
        |  python packages/nvoos-mcp-client-py/scripts/sync-vectors.py
        v
packages/nvoos-mcp-client-py/conformance/wire.json   <- byte-identical copy
```

- The **TypeScript** runner (`node --test test/conformance.test.mjs`) tests the built `dist/`.
- The **Python** runner (`uv run pytest`) tests the source.
- CI runs both plus `sync-vectors.py --check`, so a copy that drifts fails the build.

A vector only one language satisfies is a **contract defect**, not a passing test. When the two
disagree, the vectors win.

## Gates

| Gate | Command |
|---|---|
| Licence boundary | `bash bin/check-license-boundary.sh` |
| Metadata parity (npm ↔ registry) | `php bin/check-npm-parity.php` |
| SPDX headers | `php bin/add-spdx-headers.php` (dry) |
| Docs contract | `php bin/check-file-docs.php --strict` |
| Domain purity | `php bin/check-domain-purity.php` |
| Polyglot conformance | `.github/workflows/polyglot-conformance.yml` |

`check-license-boundary.sh` covers `.js/.ts/.mjs/.cjs` **and `.py`**, but only for the `packages/`
tree — the Python client is the reason `.py` was added.

## Adding a fourth language

1. Write the runner **against `conformance/wire.json` first**, not against `src/client.ts`. If the
   vectors are ambiguous, that ambiguity is the finding.
2. Copy the vectors mechanically with a `sync-vectors.py --check`-style drift gate. Two homes are
   only safe with a gate.
3. Add the language to `.github/workflows/polyglot-conformance.yml` next to the existing two.
4. Licence: **MIT**, and it must declare it with the modern mechanism (PEP 639 for Python:
   `license = "MIT"` + `license-files`, and **no** `License ::` classifier).

## Pitfalls

- **`npm test` in `packages/nvoos-mcp-client` does not work.** It declares `vitest run` with no
  `devDependencies`, and vitest is not installed in this repo. Use `npm run test:conformance`
  (finding F-6).
- **`dist/` is committed and must match a fresh build.** CI asserts it; rebuild with the pinned
  `typescript@5.9.3` rather than a floating one.
- **Both clients send `Accept: application/json` alone**, not the spec's
  `application/json, text/event-stream`, because neither parses SSE (finding F-5, declared in the
  vectors' `knownDeviations`). Do not "fix" it by advertising a stream the client cannot read.
- **`urllib` re-cases header names** (`MCP-Protocol-Version` → `Mcp-protocol-version`). HTTP field
  names are case-insensitive; assert the request contract before the transport, not on the wire.
- **`.env.example` is not a config source.** The tool pack reads real environment variables only.

## References

- Proposal: [`174-polyglot-boundary-and-cross-language-sdk-proposal.md`](../docs/project/proposals/174-polyglot-boundary-and-cross-language-sdk-proposal.md)
- Plan: [`174-polyglot-boundary-and-cross-language-sdk-implementation-plan.md`](../docs/project/proposals/174-polyglot-boundary-and-cross-language-sdk-implementation-plan.md)
- Licence doctrine: [`docs/developer/licence-transitions.md`](../docs/developer/licence-transitions.md)
- Skill: `.agents/skills/mcp-ai-wpoos-polyglot-boundary/SKILL.md`
