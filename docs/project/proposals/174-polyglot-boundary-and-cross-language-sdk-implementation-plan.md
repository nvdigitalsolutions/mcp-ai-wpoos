# Implementation Plan — Polyglot Boundary Strategy (Proposal 174)

**Companion to:** [`174-polyglot-boundary-and-cross-language-sdk-proposal.md`](./174-polyglot-boundary-and-cross-language-sdk-proposal.md)
**Date:** 2026-11-30
**Research basis:** proposal §3 (standards review is inline there — no separate research file)
**Status:** ✅ **PHASES 0–4 MERGED, PHASE 5 IN REVIEW** — `#8539` (0–1), `#8542` (2), `#8543` (3), `#8544` (4), `#8546` (5). Every phase has shipped; what remains is recorded as findings and owner decisions, not as unstarted phases.

| Phase | State | Evidence |
|---|---|---|
| 0 — Truth and gates | ✅ **complete** (8 items, 0.5 substituted) | commit `8d7ccb4207`; `check-npm-parity.php` green over 26 packages; `packages/` inside the licence gate and negative-tested |
| 1 — Client package | ✅ **package landed**, adoption deferred | commit `a52dc2ed07`; `packages/nvoos-mcp-client` builds, 22 tests pass, oracle assertion-diff empty |
| 2 — Generated types | ✅ **merged** (`dc5b381f53`) | PR [#8542](https://github.com/nvdigitalsolutions/mcp-ai-wpoos/pull/8542). `packages/nvoos-tool-types`: TS and Zod emitters driven by a `tools/list` fixture, `--check` drift gate, 18 tests; emitted types clean under `tsc --strict` |
| 3 — Tool pack | ✅ **merged** (`ce2e32baec`) | PR [#8543](https://github.com/nvdigitalsolutions/mcp-ai-wpoos/pull/8543). `addons/nvoos-mcp-tool-pack`: `2026-07-28` server, 3 read-only tools, 114 tests, zero runtime deps; `ts:addons` 887 → 901 files with 0 violations |
| 4 — Python client | ✅ **merged** (`c1d4ff7422`) | PR [#8544](https://github.com/nvdigitalsolutions/mcp-ai-wpoos/pull/8544). `packages/nvoos-mcp-client-py`: 21 shared vectors green in both languages, 30 Python tests, wheel and sdist build, drift gate wired into CI |
| 5 — Consolidation | 🚧 **in review** — PR [#8546](https://github.com/nvdigitalsolutions/mcp-ai-wpoos/pull/8546) | `.context/polyglot-boundary.md`, the `mcp-ai-wpoos-polyglot-boundary` skill, a `Licence` column in `packages/README.md` (23 MIT + 1 GPL), the three tiers in `licence-transitions.md`, seven cross-links, and F-2 closed |

---

## 0. Shape of the work

Six phases. Only Phase 1 changes a production surface; Phase 3 is independent of Phases 1–2 and can run in parallel; Phase 4 is gated on Phase 1's vectors existing.

The ordering is deliberate: **make the licence and metadata claims true before building anything.** Phases 2–4 all generate or declare licence and version metadata, so a broken gate at Phase 0 propagates into every later phase. The last week of relicensing work (#8483, #8486) established exactly this order and the machinery to enforce it — this plan reuses it rather than inventing a parallel process.

| Phase | Deliverable | Risk | Blocks |
|---|---|---|---|
| 0 | Licence doctrine recorded + metadata parity gates | none | 1, 2, 3, 4 |
| 1 | `nvoos-mcp-client` extracted and adopted | low | 2, 4 |
| 2 | Generated tool types + drift gate | medium | — |
| 3 | TS tool pack authoring its own tools | medium | — |
| 4 | Python client on shared vectors | low | — |
| 5 | Consolidation, docs, skill | none | — |

---

## 1. Licensing doctrine and recommendations

### 1.1 The doctrine that emerged last week (evidenced, not asserted)

The 2026-11-29 work established a coherent three-way doctrine. Current, verified state:

| Tree | Licence | Why |
|---|---|---|
| `lib/core` | **MIT** | Engine; consumed across the licence boundary |
| `lib/forms-core` | **MIT** | Shared ingress ladder; consumed by a GPL product *and* a proprietary one (#8486) |
| `lib/craft-adapter` | **MIT** | Adapter for a non-distributed host |
| `lib/wordpress-adapter` | **GPL-3.0-or-later** | Ships inside the GPL plugin |
| `lib/laravel-adapter` | **Proprietary** | Relicensed 2026-11-29 (#8483) — commercial runtime |
| `includes/` | **GPL-3.0-or-later** | WordPress.org distribution |
| `addons/pro/includes`, `addons/canvas` | **Proprietary** | Commercial addons |
| `docker/laravel/` | `LicenseRef-Proprietary` | Commercial admin (149) |
| `addons/nvoos-astro-bridge` (PHP) | `proprietary` | Commercial storefront runtime |
| `addons/nvoos-astro-bridge/src/` | **MIT** | `src/LICENSE`: "MIT License — Astro CMS admin SPA (`src/` only)" |
| `packages/*` | **MIT × 24**, **GPL-3.0-or-later × 1** | `docs-scopes.json` `ts:packages` fallback = MIT |
| `examples/nvoos-dictate` | `LicenseRef-Proprietary` | Commercial app |

Three rules fall out of that table, and they are already machine-enforced rather than merely documented:

1. **MIT is the shared-kernel licence.** Anything designed to be consumed across a licence boundary is MIT — permissive enough for both GPL and proprietary consumers to absorb, which is the polyglot-Shared-Kernel rule in practice (proposal §3.6).
2. **GPL-3.0-or-later is the distribution-channel licence.** It applies where WordPress.org demands it, or where the file is a derivative of something that does (`bin/`).
3. **Proprietary is the sold-product licence.** It never appears in a tree that a permissive consumer must absorb.

Enforcement is two mechanisms, both already live: `bin/check-license-boundary.sh` (directional tree assertions, `license-boundary.yml`) and `bin/add-spdx-headers.php` + `.github/docs-scopes.json` (13 scopes, per-scope `manifest` + `fallback`, generated headers). Attribution is **generated** — esbuild banners (#8319) and generator banners (#8317) — not hand-maintained.

### 1.2 Recommendations

#### L-1 — The client package is MIT, and **no relicensing is required**

This closes OQ-1 and OQ-5 in proposal §0.2 with existing facts rather than a new decision.

- `docs-scopes.json` declares `ts:packages` → `fallback: MIT`.
- 24 of 25 packages already ship `"license": "MIT"`.
- `addons/nvoos-astro-bridge/src/LICENSE` is **already MIT**, scoped to `src/` only — which is precisely the directory the client lives in.

**Therefore Phase 1.1 is a move, not a reimplementation, and the extraction is MIT → MIT.** The one thing to check before moving: the `src/LICENSE` text says "Astro CMS admin SPA (`src/` only)". The new package's `LICENSE` must drop the parenthetical, because in the package the whole tree *is* the licence scope. Keep the copyright line unchanged.

#### L-2 — Keep `nvoos-mcp-bridge` **GPL-3.0-or-later**. Do not "tidify" it to MIT.

It is the single outlier against a MIT default, which invites a future contributor to correct it. That correction would be a **relicensing bug**, not a fix:

- `packages/nvoos-mcp-bridge/bin/*` is byte-synced from `bin/mcp-bridge.js` (`sync-from-bin.js`).
- `bin/` falls under the `ts:bin` scope, `fallback: GPL-3.0-or-later`.
- A GPL file copied byte-identically into an MIT package is a derivative whose copy must remain GPL. The bytes are identical by design; the licence follows the source.

**Action is to make the exception explicit and enforced**, not to change the licence:

```jsonc
// .github/docs-scopes.json — add
{
  "name": "ts:packages-mcp-bridge",
  "paths": ["packages/nvoos-mcp-bridge/**/*.{ts,tsx,js,jsx,mjs,cjs}"],
  "manifest": "package.json",
  "fallback": "GPL-3.0-or-later",
  "comment": "Byte-synced from bin/mcp-bridge.js (ts:bin, GPL). The copy inherits GPL. Do not relicense."
}
```

and place it **before** `ts:packages` so the more specific path wins. Add a one-line comment in `packages/nvoos-mcp-bridge/package.json` is not possible (JSON), so put the reason in its `README.md` under a "Licence" heading instead.

#### L-3 — Add a `packages/` tree to the licence boundary gate

**Verified gap:** `bin/check-license-boundary.sh` contains **zero** references to `packages`. The npm estate is covered only by the *documentation* contract (`add-spdx-headers.php`), which checks headers — not the `license` field in `package.json`, and not cross-tree directionality.

Add to `bin/check-license-boundary.sh`, in the product-tree section:

```bash
# packages/ is MIT by manifest (.github/docs-scopes.json ts:packages),
# except nvoos-mcp-bridge, which is byte-synced from GPL bin/ and must stay GPL.
check_tree_except "packages" "GPL"         "GPL (packages/ is MIT)"        "nvoos-mcp-bridge"
check_tree_except "packages" "Proprietary" "Proprietary (packages/ is MIT)" "nvoos-mcp-bridge"
check_tree "packages/nvoos-mcp-bridge" "MIT" "MIT (bridge is GPL — byte-synced from bin/)"
check_tree "packages/nvoos-mcp-bridge" "Proprietary" "Proprietary (bridge is GPL)"
```

`check_tree_except` is a new two-line wrapper over `check_tree` that filters the offender list by a path substring; the existing `show_offenders` output stays unchanged.

#### L-4 — Add a metadata-parity gate (closes G-7 permanently)

G-7 is a live defect: the official registry serves `0.1.0-alpha.4` while npm serves `0.1.0-alpha.5`. Add `bin/check-npm-parity.php`, run in `license-boundary.yml`:

For every `packages/*/package.json`:

| Assertion | Failure mode it prevents |
|---|---|
| `license` is a valid SPDX expression | Opaque strings that licence scanners cannot evaluate |
| `license` matches the manifest fallback for its scope, unless listed in `exceptions` | Silent drift between `.github/docs-scopes.json` and the package |
| If `server.json` exists: `name === mcpName` | Registry namespace not tied to the ownership proof |
| If `server.json` exists: `version === package.version` | **G-7** |
| If `server.json` exists: `packages[0].identifier === package.name` and `packages[0].version === package.version` | Consumers pinned to a version the registry does not serve |

**Then republish the bridge record** so `isLatest` matches npm, and verify against `https://registry.modelcontextprotocol.io/v0/servers?search=nvoos`.

#### L-5 — Python client is MIT with PEP 639 metadata

There is no Python licence precedent in the tree, so introduce the standard rather than a house style. Per PEP 639 (Core Metadata 2.4):

```toml
[project]
name = "nvoos-mcp-client"
license = "MIT"                    # SPDX expression, string form
license-files = ["LICENSE"]        # replaces the deprecated license = {file = ...} table

# Do NOT add:
#   classifiers = ["License :: OSI Approved :: MIT License"]   (deprecated by PEP 639)
#   license = { text = "MIT" }                                 (deprecated table form)
```

`License-Expression` then appears in the built metadata automatically. Consistent with `lib/core`, `lib/forms-core`, and `packages/*` — a Python consumer can absorb it under the same terms as the TS client.

#### L-6 — The tool pack's licence is decided by its dependencies, not by preference

| Shape | Licence | Constraint |
|---|---|---|
| Standalone, zero runtime deps, published as a package | **MIT** | Nothing GPL enters the process |
| Imports anything from `includes/` (GPL) | **GPL-3.0-or-later** | GPL linkage |

**Recommendation: keep it dependency-free so MIT remains available**, mirroring `nvoos-mcp-bridge`'s zero-dependency discipline. A tool pack that needs a GPL helper is a sign the tool belongs in PHP, not TypeScript.

#### L-7 — Accept the MIT patent-grant gap, in writing

Industry guidance is consistent: MIT is the default for libraries (maximum permissiveness, zero friction), and Apache-2.0 is MIT **plus** an express patent grant with defensive termination, a modified-files notice, and NOTICE-file propagation — for patent-sensitive code or company-contributed projects.

**Recommendation: stay MIT.** Switching one package to Apache-2.0 would break the uniform-licence property that makes the 25-package tree absorbable in either direction, and NOTICE propagation interacts badly with the byte-sync and generated-banner disciplines. Record the trade-off in the plan and revisit only if a genuinely patentable technique is contributed to the client.

#### L-8 — Keep DCO, no CLA; keep SPDX headers generated

171 OQ-3 already decided **DCO, no CLA**. Extend that to the new packages: it keeps contribution cost near zero, and the relicensing question stays academic because NV owns the tree. Do not hand-write headers — `bin/add-spdx-headers.php` already reads the scopes manifest and supports `--scope=`, so a new package is one manifest entry plus a tool run.

#### L-9 — Publish the licence matrix in `packages/README.md`

24 MIT + 1 GPL with no visible reason is a consumer trap: an integrator resolving all `@nvdigitalsolutions/*` will reasonably assume uniform terms. Add a `Licence` column to the package table and one sentence naming the `nvoos-mcp-bridge` derivation. This is a documentation fix for a real licensing hazard — it costs one table.

### 1.3 The eight-artefact relicence checklist

Derived from #8483 (`Relicense the Laravel adapter as proprietary`), which touched exactly these in one commit. Use it verbatim for any future relicence — including if L-2 is ever revisited.

| # | Artefact | #8483 evidence |
|---|---|---|
| 1 | `LICENSE` / `LICENSE.txt` new text | `lib/laravel-adapter/LICENSE.txt` +83 |
| 2 | Every source file's SPDX header | `src/Adapter/*.php`, migrations, `resources/professions/LICENCE.md` |
| 3 | Manifest field (`composer.json` / `package.json`) | 2 lines |
| 4 | `README.md` licence section | +15 |
| 5 | `bin/check-license-boundary.sh` entry | +14 |
| 6 | `.github/workflows/license-boundary.yml` (new tree only) | +1 |
| 7 | Mirror/sync workflow — public or private target | `sync-nvoos-laravel-adapter.yml` +46/−… |
| 8 | `.context/` + folder `README.md` | `.context/cross-platform-extraction.md` |

Item 7 is the one that is easy to miss and expensive to get wrong: a relicence that leaves the mirror public is a distribution error, not a paperwork one.

### 1.4 What not to do

- **Do not relicense `nvoos-mcp-bridge` to MIT** (L-2). It is a deliberate GPL derivative.
- **Do not introduce a CLA** for the new packages (L-8).
- **Do not add Apache-2.0** to one package in a MIT tree (L-7).
- **Do not hand-edit SPDX headers** — regenerate from the manifest.
- **Do not rely on `.github/docs-scopes.json` as a licence gate.** It is a documentation-header contract; it does not check `package.json`, `composer.json`, `server.json`, or directionality (L-3).

---

## 2. Ground truth — re-verify before starting

| Claim | Verify with | Expected |
|---|---|---|
| `lib/core` is MIT, zero deps | `node -e "…composer.json"` / `composer show --direct` | MIT, `php` only |
| `forms-core` exists and is MIT | `ls lib/forms-core` | `LICENSE`, `composer.json` (MIT) |
| `laravel-adapter` is proprietary | `lib/laravel-adapter/composer.json` | `proprietary` |
| astro-bridge `src/` is MIT | `head -3 addons/nvoos-astro-bridge/src/LICENSE` | MIT, `src/` only |
| `packages/` is 24 MIT + 1 GPL | histogram of `packages/*/package.json` | 24 / 1 |
| The outlier is the bridge | per-package check | `nvoos-mcp-bridge` |
| Bridge is byte-synced from GPL `bin/` | `packages/nvoos-mcp-bridge/sync-from-bin.js` | copies `bin/mcp-bridge*.js` |
| `packages/` absent from the boundary gate | `grep -c packages bin/check-license-boundary.sh` | `0` |
| Registry record is stale | registry API `?search=nvoos` | record `alpha.4`, npm `alpha.5` |
| Two first-party listings exist | same | bridge `active`, gateway `isLatest` 0.3.1 |
| 066 ceilings | proposal 066 §Motivation | 2,048 tools, ~20 KB, root `type` |
| No `.changeset/` | `ls -d .changeset` | absent |

If any row differs, update proposal §4 before executing, not after.

---

## Phase 0 — Truth and gates (2–3 days)

**Goal:** every licence and version claim in the tree is either true or fails the build.

| # | Task | Detail | Done when |
|---|---|---|---|
| 0.1 | **Fix G-7** | Bump `packages/nvoos-mcp-bridge/server.json` `version` and `packages[0].version` to match npm; `mcp-publisher validate`; republish; confirm `isLatest` matches | Registry API shows the npm version |
| 0.2 | **`bin/check-npm-parity.php`** | Assertions in L-4, table-driven, exit 1 on any mismatch | Runs red against today's tree (G-7), green after 0.1 |
| 0.3 | **Extend the boundary gate** | `check_tree_except` + four assertions from L-3 | `bin/check-license-boundary.sh` green; deleting a header from `packages/nvoos-api` fails it |
| 0.4 | **Manifest exception** | `ts:packages-mcp-bridge` scope from L-2, ordered **before** `ts:packages` | `add-spdx-headers.php --scope=ts:packages-mcp-bridge` reports GPL |
| 0.5 | ~~**`.changeset/`**~~ | **SUBSTITUTED.** The repo has no workspace root (25 independently-versioned packages, one publish workflow each), so Changesets cannot manage them without a restructure that touches install and CI. The version discipline is now the parity gate (0.2), which is the part that actually prevents the defect. Changesets may return if `packages/` ever becomes a workspace. | `npm run quality:npm-parity` green; no `.changeset/` required |
| 0.6 | **Publish hardening** | `--provenance` in the npm workflow; `attw` step; granular token (not classic automation) | Dry-run publish emits a provenance statement |
| 0.7 | **Licence matrix doc** | `packages/README.md` licence column + bridge sentence (L-9) | Table lists 25 licences, 1 exception explained |
| 0.8 | **Record OQ-1/OQ-5 outcome** | Update proposal §0.2 to "resolved by L-1/L-2" | Proposal no longer lists them as open |

**Exit criteria:** all five gates run in CI; the parity gate catches G-7 before the fix and passes after; `packages/` is inside the boundary gate; no package's metadata is unverified.

**Why this phase cannot be skipped:** Phases 2 and 4 both emit licence metadata. If the gate is soft, the generator will happily emit a wrong `license` field into 2 packages and a Python wheel before anyone notices — the same failure G-7 already demonstrates on a public channel.

---

## Phase 1 — `nvoos-mcp-client` (5–8 days)

**Goal:** one client, consumed by the app that already proves the wire works.

### 1.1 Move, don't rewrite

```text
addons/nvoos-astro-bridge/src/lib/mcp-client.ts      →  packages/nvoos-mcp-client/src/client.ts
addons/nvoos-astro-bridge/src/lib/__tests__/mcp-client.test.ts  →  packages/nvoos-mcp-client/test/wire.test.ts
addons/nvoos-astro-bridge/src/LICENSE                →  packages/nvoos-mcp-client/LICENSE   (drop "(`src/` only)")
```

Both source files are MIT (L-1), so this is a move within an MIT→MIT path. Keep the copyright line and the `SPDX-License-Identifier` header; regenerate the header with `bin/add-spdx-headers.php --scope=ts:packages` rather than hand-writing it.

### 1.2 The oracle rule

The ported test file must pass **with zero edits**. It currently asserts the exact header set, the `_meta` envelope, and the name-mirrored-in-three-places rule. If generalising the client requires changing the test, the generalisation has changed behaviour — stop and justify it in the PR description.

This is the whole reason Phase 1 is low-risk: the wire behaviour is already proven, and the proof moves with it.

### 1.3 Surface

```ts
export interface McpClientOptions {
  baseUrl: string;                    // was hardcoded '/mcp'
  fetch?: typeof fetch;               // injectable
  protocolVersion?: string;           // default '2026-07-28'
  credentials?: RequestCredentials;   // default 'same-origin'
  headers?: Record<string, string>;   // auth goes here, never guessed
}

export class McpAuthError extends Error {}
export class McpProtocolError extends Error {}
export class McpToolError extends Error {}

export function createMcpClient( options: McpClientOptions ): McpClient;
```

| Capability | Source of the requirement |
|---|---|
| `baseUrl` / `fetch` / `headers` injection | G-1 |
| `callTool` — behaviour byte-identical to today | oracle |
| `listTools(cursor)` + `nextCursor` | proposal §3.1 |
| `resultType: "input_required"` → continue | MRTR, §3.1 |
| `outputSchema` validation hook (opt-in) | §3.3 |
| Typed errors; 401 → `McpAuthError` | replaces a string throw |

**Not included:** retries, queues, caching, retry-after policy. `nvoos-http-client` and `nvoos-sse-client` own those; compose, don't duplicate.

### 1.4 Packaging

- ESM-only, matching `nvoos-api` and the rest of the estate. Do **not** add a CJS build: no current consumer needs `require`, and a dual build doubles the `attw` surface.
- `exports` map, `types` first: `{ ".": { "types": "./dist/index.d.ts", "import": "./dist/index.js" } }`.
- `files: ["dist/", "README.md", "LICENSE"]`, `engines: { node: ">=18" }`.
- Zero runtime deps.
- Publish `0.1.0-alpha.1` with `--provenance --access public`.

### 1.5 Adoption

- Point `DesignView.tsx` at the package.
- Delete `addons/nvoos-astro-bridge/src/lib/mcp-client.ts` and its test **in the same PR** (risk R-5: four surfaces must not become five).
- Run `bin/add-spdx-headers.php` so the deleted file's scope accounting stays clean.

**Exit criteria:** oracle test green and unmodified; zero hand-rolled `Mcp-Method` construction anywhere except the package; publish dry-run shows provenance; Astro Bridge's `/manage` Design tab loads against the package.

---

## Phase 2 — Generated tool types (6–10 days)

**Goal:** no hand-written wire type in the tree, and drift fails CI.

| # | Task | Detail |
|---|---|---|
| 2.1 | Capture fixtures | `tools/list` payloads for 3 assistant scopes → `tests/fixtures/mcp/<scope>.json`. CI must not need a live site. |
| 2.2 | Generator | `packages/nvoos-tool-types/src/`: schema → `.d.ts` + Zod validator pair. One source, two outputs. |
| 2.3 | Assistant scoping | `--assistant=<slug>` is required, not defaulted (D-6). Refuse to emit a global catalog. |
| 2.4 | Drift hotspots | Explicit fixtures + assertions for **enums, unions, nullable, `additionalProperties: false`**. |
| 2.5 | Missing `outputSchema` | Emit `unknown`. Never guess. Assert in a test that a schema-less tool yields `unknown`, not `any`. |
| 2.6 | Budgets | Fail generation if the module exceeds the 066 ceilings for its scope (tool count, per-schema bytes, slug length). |
| 2.7 | Drift gate | CI: regenerate, `git diff --exit-code`. |
| 2.8 | Prove it | Consume generated types in `DesignView.tsx`; delete the corresponding hand-written generics. |

**Design constraint:** generated output is a committed artefact, reviewed as a diff. It is not built at publish time — a published package whose types were generated from a live site at publish time is unreproducible.

**Exit criteria:** `grep -r "inputSchema" --include=*.ts` finds matches only under generated output and the generator; a changed fixture fails CI until regenerated.

---

## Phase 3 — TS tool pack (5–7 days, parallel to 1–2)

**Goal:** a TypeScript surface that authors tools.

| # | Task | Detail |
|---|---|---|
| 3.1 | Scaffold | `addons/mcp-tool-pack/`, copying `mcp-wordpress-gateway`'s structure **minus** `mcp-wordpress` and its deep `dist/` imports |
| 3.2 | Keep | `McpServer` + `StreamableHTTPServerTransport`, stateless serving, `X-MCP-Token` timing-safe auth with rotation window, `/healthz`, registration-time policy, `node --test` suite |
| 3.3 | Drop | the upstream package, the `check:pins` gate (no upstream to pin) |
| 3.4 | Add | 3–5 tools that are genuinely better in TS: DOM/browser automation, screenshot diff, `crypto.subtle` |
| 3.5 | Registry | `server.json` + `mcpName` from the bridge's proven shape; `transport: streamable-http` or `stdio` per form factor |
| 3.6 | Licence | MIT if dependency-free (L-6); add to the parity gate |
| 3.7 | Verify | Remote Sites → MCP Server → Discover Tools → per-assistant gating (041) |
| 3.8 | Ship | Velocity deploy (055 flow) + registry publish (proven twice already) |

**Rule:** no tool in the pack may have a PHP twin. A duplicated tool is a defect (risk R-8) — it creates two sources of truth for one behaviour.

**Exit criteria:** assistant calls a TS-authored tool; the same PR touches zero files under `includes/` or `lib/`.

---

## Phase 4 — Python client (5–8 days, after Phase 1)

**Goal:** prove the contract is language-neutral, not TypeScript-shaped.

| # | Task | Detail |
|---|---|---|
| 4.1 | Package | `packages/nvoos-mcp-client-py/`, `src/` layout, `pyproject.toml` (PEP 621 + PEP 639 per L-5), `uv` |
| 4.2 | Port from vectors | Implement against `conformance/*.json`, **not** against the TS source |
| 4.3 | Vector sync | Byte-copy vectors from the TS package with a `sync-vectors.py`, CI fails on drift — same discipline as `sync-from-bin.js` |
| 4.4 | Publish | Trusted Publishing (OIDC) to PyPI; no long-lived token |
| 4.5 | Matrix | Shared vector runner in CI executes TS **and** Python against the same files |

**Exit criteria:** identical vector set green in both languages; a deliberately broken vector fails both.

---

## Phase 5 — Consolidation (2–4 days)

1. `packages/README.md` — add both new packages, licence column already in from 0.7.
2. `.context/` entry: one page naming the three tiers and the licence doctrine in §1.1.
3. New skill `mcp-ai-wpoos-polyglot-boundary` — the doctrine, the gate commands, the eight-artefact checklist.
4. Cross-link 054, 055, 061, 066, 145, 166, 171.
5. Update 054 and 055 status lines: both describe shipped work as pending (F-2).
6. Record the licence matrix (L-9) in the docs index.

---

## 6. Validation matrix

| Gate | Command | Blocks merge |
|---|---|---|
| Licence boundary | `bin/check-license-boundary.sh` | yes |
| Metadata parity | `php bin/check-npm-parity.php` | yes |
| SPDX headers | `php bin/add-spdx-headers.php` (dry-run) | yes |
| Docs contract | scope audit (166) | yes |
| Wire conformance (TS) | `npm test -w @nvdigitalsolutions/nvoos-mcp-client` | yes |
| Wire conformance (Py) | `uv run pytest` | yes (from Phase 4) |
| Type drift | regenerate + `git diff --exit-code` | yes (from Phase 2) |
| Package resolution | `attw --pack` | yes |
| Domain purity | `bin/check-domain-purity.php` | yes — `lib/core` unchanged is the assertion |

---

## 7. Rollback

| Phase | Rollback |
|---|---|
| 0 | Gates are additive; revert the workflow step. The registry republication is forward-only — fix by republishing, never by deleting the record. |
| 1 | The package is additive until 1.5. If adoption regresses, restore the private client from git and revert the dependency, leaving the package published but unused. |
| 2 | Generated output is committed; revert the commit. The gate only fails on drift, so reverting both output and fixture together is clean. |
| 3 | Separate deployment; remove the Remote Sites connection and stop the Velocity app. No PHP change to revert. |
| 4 | Independent artefact; unpublish is avoidable — yank instead. |

---

## 8. Sequencing and effort

```mermaid
gantt
    dateFormat  YYYY-MM-DD
    axisFormat  %d %b
    section Decisions
    Phase 0 truth and gates      :p0, 2026-12-01, 3d
    section Build
    Phase 1 client               :p1, after p0, 8d
    Phase 3 tool pack            :p3, after p0, 7d
    Phase 2 generated types      :p2, after p1, 10d
    Phase 4 python client        :p4, after p1, 8d
    section Close
    Phase 5 consolidation        :p5, after p2, 4d
```

| Phase | Days | Parallel with |
|---|---|---|
| 0 | 2–3 | — |
| 1 | 5–8 | 3 |
| 2 | 6–10 | 4 |
| 3 | 5–7 | 1 |
| 4 | 5–8 | 2 |
| 5 | 2–4 | — |
| **Critical path** | **~25 days** | 0 → 1 → 2 → 5 |

Phase 3 shares no files with Phases 1–2 and can be assigned to a second agent without a write-scope collision. Phase 4 shares only the vector fixtures.

---

## 9. Risks specific to execution

| # | Risk | Mitigation |
|---|---|---|
| X-1 | Editing the ported oracle "just a little" to make the move work | 1.2 makes this a stop condition; reviewer checks `git diff` on the test file is empty |
| X-2 | Emitting a global catalog by default | `--assistant` is required with no default (2.3) |
| X-3 | Generated validators drifting from generated types | Single source emits both (§3.5 of the proposal); a test asserts a bad payload fails |
| X-4 | The tool pack acquiring a GPL dependency | L-6; the parity gate fails a MIT declaration when a GPL module is imported |
| X-5 | Vector files diverging between TS and Python | Byte-sync + CI drift check (4.3) |
| X-6 | Someone "fixes" the GPL bridge to MIT | L-2 comment in the manifest **and** a positive `check_tree` assertion that the bridge is GPL |
| X-7 | Registry republished without a version bump | 0.2 asserts equality; republishing the same version is a no-op that the gate reports |

---

## 10. Definition of done

### Execution notes (2026-11-30)

Four decisions taken while executing, recorded here because the plan above assumes otherwise:

1. **`.changeset/` substituted** (Phase 0.5). No workspace root exists; adding one to satisfy a tool would have been a bigger change than the problem. The parity gate replaces it.
2. **`attw` deferred** (Phase 0.6). The estate is ESM-only by design, so `attw`'s CommonJS resolution checks flag expected, non-actionable warnings; wiring a networked tool into every publish would add a failure mode that blocks releases. Revisit only if a consumer needs CJS.
3. **Client default endpoint is optional, not required.** The plan specified `baseUrl: string` required; that would have forced an edit to the oracle test. Keeping `endpoint` optional (default `/mcp`) preserves the oracle unmodified, which is the stronger constraint. The plan text stands as written; the code is the resolution.
4. **`nvoos-mcp-client` is not yet a dependency of the Astro Bridge.** Adoption needs its install, so the private client remains until then. This is one package added, not a fifth hand-rolled surface: nothing consumes it yet, and deleting the private client first would point the SPA at an uninstalled module.

**New finding F-3.** `npm-publish.yml` and `npm-publish-alpha.yml` both trigger on `v*.*.*-alpha.*`, so one tag dispatches both publishers. The second publish of the same version must fail at npm. Not fixed here — choosing the canonical workflow is an owner decision, and deleting the wrong one breaks releases.

### Execution notes (2026-12-01) — Phases 2 and 3

**Phase 2 (`packages/nvoos-tool-types`, PR #8542).**

1. **The emitter writes source text, not runtime schemas.** `z.fromJSONSchema()` is
   experimental in Zod, and importing `z` would couple every consumer to a Zod major.
   The generator emits either TS type declarations or Zod schema *source* from the
   same fixture, so `--check` is a plain text diff and the output type-checks under
   `tsc --strict` with no runtime dependency.
2. **The fixture is synthetic, and says so.** `tests/fixtures/mcp/tools-example.json`
   carries a `_comment` stating it was authored for the generator, because there is
   no live site in this repository to capture from. The generator is fixture-driven,
   so replacing it with a real capture needs no code change — but nothing here should
   be described as reflecting a real site.
3. **`DesignView.tsx` adoption stays deferred.** It needs the dependency install, and
   wiring synthetic types into the SPA would be fake precision.

**Phase 3 (`addons/nvoos-mcp-tool-pack`, PR #8543).** Naming, then four substantive
corrections, all from re-reading the published specification rather than the sketch.

1. **Location: `addons/nvoos-mcp-tool-pack/`, not `packages/`.** It is a productised
   first-party addon, so it takes the `nvoos-` prefix used by `nvoos-astro-bridge`,
   `nvoos-design-system` and `nvoos-wifi`. That also separates it from `mcp-gateway`
   and `mcp-wordpress-gateway`, which are role-named **proxies**; this pack authors
   its own catalogue. npm name `@nvdigitalsolutions/nvoos-mcp-tool-pack`,
   `private: true` until published.
2. **`resultType` is mandatory, and server identity moved into `_meta`.** Every result
   carries `resultType: "complete"`; `server/discover` has no top-level
   `protocolVersion` or `serverInfo`, and reports identity at
   `_meta["io.modelcontextprotocol/serverInfo"]`. `server/discover` and `tools/list`
   carry **both** `ttlMs` and `cacheScope`.
3. **Header validation is a MUST, and its failure code is not `-32602`.**
   `MCP-Protocol-Version` and `Mcp-Method` on every request, `Mcp-Name` on
   `tools/call`; missing or disagreeing is `-32020` at HTTP 400. `Mcp-Name` may
   arrive in the `=?base64?…?=` sentinel form and must be decoded before comparison.
   A missing `_meta` field stays `-32602`; an unsupported version is `-32022` at
   HTTP **400** (the sketch had 200); an unknown **method** is `-32601` at HTTP
   **404**, while an unknown **tool** stays `-32602` at HTTP 200. The two are not
   the same failure and must not share a status.
4. **`Origin` validation is a MUST with HTTP 403**, not optional hardening, and it
   runs before authentication so an unauthenticated caller cannot reach the body
   reader. The bind defaults to `127.0.0.1` (the spec's SHOULD).
5. **The token is required in every environment.** The plan implied a
   production-only gate; that variant is one forgotten environment variable away
   from an open tool surface, so the server refuses to start instead.
6. **The legacy lane is deliberate and narrow.** Answering `initialize` while
   rejecting every subsequent header-less request would be half-support — worse than
   none. A request with neither the header nor `_meta` is served in the `2025-11-25`
   body shape, POST-only and session-less; `MCP_TOOLPACK_ALLOW_LEGACY=0` turns it off.

**Validation caveat worth recording.** `check-file-docs.php` skips files that are
dirty relative to the index, so running it against a brand-new untracked folder is a
**false green** — it reports `New files: 0, violations: 0`. The number that actually
validates Phase 3 is `ts:addons` going from **887 to 901** files with
`overview_missing` unchanged, produced by staging the folder into a scratch index and
running `--strict --allow-dirty`.

**New finding F-4.** No CI job runs a test suite for `addons/**` or `packages/**`:
`javascript-tests.yml` executes the root `npm test` (Jest), and `lint:js` covers only
`assets/js` and `src`. The 114 Phase 3 tests and the 18 Phase 2 tests therefore run
locally and never in CI — the conformance claim is real but unenforced on merge.
Adding a per-package `node --test` / `vitest` matrix job is follow-up work, not part
of these PRs.


### Execution notes (2026-12-01) — Phase 4

**The vectors had to be created first.** The plan's 4.2 says "implement against
`conformance/*.json`, not against the TS source" and 4.3 says "byte-copy vectors
from the TS package" — but Phase 1 shipped only vitest assertions, no vector
files. Phase 4 therefore begins by extracting the contract from
`test/wire.test.ts` and `test/extensions.test.ts` into 21 declarative cases. That
extraction is the phase's most valuable artefact: it is what makes the port a
re-derivation rather than a transliteration, and the only reason a vector that
one language satisfies can be called a defect.

**Where the implementation differs from the plan text:**

1. **Location and layout are as planned.** `packages/nvoos-mcp-client-py/`, `src/`
   layout, PEP 621 metadata, `uv` for the environment. Import name is
   `nvoos_mcp_client`; distribution name is `nvoos-mcp-client`.
2. **PEP 639 is real, not aspirational.** `license = "MIT"` plus
   `license-files = ["LICENSE"]`, and **no** `License ::` classifier — hatchling
   rejects the pair, and `uv build` succeeding is the proof L-5 landed.
3. **The transport seam is `(url, init) -> Response`, not `fetch`.** The shape is
   copied deliberately (a `Response` carrying `status`, `ok` and `json()`),
   because `fetch` resolves on 4xx while `urllib` raises, and normalising that
   once keeps the status-handling logic byte-identical in both languages. The
   default transport is `urllib`, so the package has no dependencies.
4. **`generateId` was added to the TypeScript client.** A vector must compare a
   literal request body, and the JSON-RPC id is otherwise random. The default is
   still `crypto.randomUUID`, so `test/wire.test.ts` keeps passing — but the
   "oracle assertion-diff is empty" claim now has exactly one additive exception,
   which is this option. The Python client exposes the same seam, so the two
   languages are tested through one hook rather than two mechanisms.
5. **`urllib` re-cases field names on the wire** (`MCP-Protocol-Version` arrives
   as `Mcp-protocol-version`, because `Request.header_items()` capitalises).
   RFC 9110 makes field names case-insensitive and every MCP server lowercases
   before lookup, so the transport test asserts case-insensitively while the
   vectors keep asserting the contract's exact spelling before the transport sees
   it.
6. **`uv.lock` is not committed.** The package is a library with zero runtime
   dependencies; pinning dev tooling is an application concern.
7. **CI is not a cross-version matrix on the TypeScript side.** The gate is the
   contract, not the Node release, and the build fetches one pinned `tsc`
   (~10 MB) instead of a full root `npm ci` (~1,100 packages). Python gets a
   3.10 / 3.13 matrix because it costs seconds with nothing to resolve.
8. **`.py` added to `check-license-boundary.sh`.** It scanned only
   `.js/.ts/.mjs/.cjs`, so Python under `packages/` would have been invisible to
   the rule that no published package may contain proprietary code.

**New finding F-5 (conformance deviation, recorded not fixed).** The transport
specification requires a client to send `Accept: application/json,
text/event-stream`. Both clients send `application/json` alone, because neither
parses an SSE response — the TypeScript README already says so ("No
streaming/SSE path yet either"). Declaring a media type we cannot read would let
a server choose a stream that fails deeper in the stack, so the deviation is
recorded in the vector file's `knownDeviations` block with the spec quote and the
reason, rather than silently conformed to. Resolving it means implementing SSE
response parsing in both languages.

**New finding F-6 (the TypeScript test script cannot run).**
`packages/nvoos-mcp-client/package.json` declares `"test": "vitest run"` with no
`devDependencies`, and vitest is not installed anywhere in this repository
(`node_modules` carries Jest). `npm test` therefore fails from a clean checkout,
and the Phase 1 "22 tests pass" figure was validated in a different environment.
The vector runner uses `node --test` for that reason. Fixing it properly means a
devDependency and a lockfile per package — a separate decision, and one that
would put a second test runner in the repo.

**Deliberate exclusion.** No PyPI Trusted Publishing workflow yet (4.4).
Publishing before review would be the wrong order, and the workflow only means
something once a release is intended.


### Execution notes (2026-12-01) — Phase 5

**L-9 landed as a column, and the first attempt was wrong.** `packages/README.md` now carries
`| Package | Description | Dependencies | Licence |` across all seven tier tables: 23 MIT rows and
one GPL. The first pass built rows with `line[:-1] + " MIT |"`, which removed the pipe closing the
Dependencies cell and rendered `| Zero  MIT |`. It was caught by rendering the table rather than
reading the diff. The rebuilt generator asserts the exact header, the exact separator, a row regex,
and that there is exactly one GPL row before it will emit a blob. **Read the rendered artefact, not
the patch.**

**The skill catalogue is now the binding constraint.** Summed `description:` frontmatter was 342
bytes under the 46,000-byte cap; this phase's skill costs 254, leaving 103. The next skill will need
a trim elsewhere first. An unquoted `: ` inside a description is invalid YAML and silently drops the
skill from the catalogue, which is why the new description is quoted.

**A local docs-contract run can be red for an environmental reason.** Validating an index built from
`origin/alpha-working` while the shared worktree sits on an older commit makes the gate enumerate a
file from the index and read its content from a tree that lacks it — `ts:packages spdx_missing=1`
for `conformance.test.mjs`, whose blob carries both headers and which passed `Documentation
Contract` in #8544. Stage a scratch index **and** confirm the worktree matches the base before
trusting a red result, and before trusting a green one.

**PyPI Trusted Publishing (4.4) is deliberately not shipped.** The workflow cannot succeed until a
trusted publisher is registered against a PyPI project, and a tag-triggered workflow that fails on
its first tag is worse than none. One owner step unblocks it: create the project on PyPI, register
this repository plus `.github/workflows/pypi-publish.yml` as its trusted publisher, and the workflow
is about a dozen lines of `pypa/gh-action-pypi-publish`.

**Two metric checkboxes stay open, deliberately:**

- *"`grep -r Mcp-Method` finds one client package and no consumer"* — there are now two client
  packages, and `addons/nvoos-astro-bridge/src/lib/mcp-client.ts` still holds the private copy that
  Phase 1.5 (adoption) was to delete. Adoption remains deferred; ticking this would be pretending.
- *"Zero hand-written wire types outside generated output"* — `packages/nvoos-tool-types` ships the
  generator, but nothing consumes its output yet, because `DesignView.tsx` adoption was deferred in
  Phase 2 for the same dependency reason.

**Still open, and not phase work:** F-3 (two alpha publish workflows firing on one tag — an owner
decision about which is canonical), F-4 (no CI suite for `addons/**`; partly closed for the two MCP
clients by `polyglot-conformance.yml`), and F-6 (the TypeScript package's `npm test` cannot run
without a devDependency decision).


---

Proposal §10 metrics, restated as executable checks:

- [ ] `grep -r 'Mcp-Method' --include=*.ts --include=*.js` finds one client package and no consumer
- [ ] `ls packages/*/package.json` → 26+ packages, every `license` matches its scope fallback or an explicit exception
- [ ] `bin/check-npm-parity.php` green; registry `isLatest` == npm version for both listings
- [ ] Zero hand-written wire types outside generated output
- [x] Same vector JSON passes in TS and Python — 21 cases in `conformance/wire.json`, both runners green
- [ ] `composer show --direct` in `lib/core` still lists only `php`
- [x] A new TS tool lands with a diff touching no PHP file — Phase 3: 18 added files, 0 PHP
- [x] `packages/README.md` states 1 GPL exception and why — Phase 5: a `Licence` column across all seven tier tables, 23 MIT + 1 GPL, with the byte-sync derivation named
- [ ] No `.changeset` file pending on merge to `alpha-working`
