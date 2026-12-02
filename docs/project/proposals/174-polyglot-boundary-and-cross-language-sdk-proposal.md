# Proposal 174 — Polyglot Boundary Strategy: Consumers, Contracts, and Why the Core Stays PHP

**Status:** 🔮 PENDING — decision required (§11)
**Date:** 2026-11-30
**Estimated effort:** 25–40 dev-days across 5 phases (§8)
**Priority:** HIGH (the boundary is already load-bearing in production; the missing piece is coherence, not capability)
**Author:** NV oOS coding agent (Zed)
**Relates to:** 015 (MCP 2026-07-28 upgrade) · 041 (MCP Apps / Remote Sites connection type) · 054 (npx bridge) · 055 (MCP Gateway) · 061 (MCP Registry publishing) · 066 (MCP client-quirk hardening) · 067 (Model Foundry — Python sidecar) · 145 (OKF core extraction + licence — the relicensing precedent) · 166 (cross-language documentation contract, P8 polyglot licence identity) · 168 (A2A conformance — the conformance-suite precedent) · 171 (bridge product architecture — the MIT extraction precedent)
**Skills:** `mcp-ai-sdk-v2-server-ops` · `mcp-ai-wpoos-astro-storefront` · `mcp-ai-wpoos-gateway-ops` · `mcp-ai-wpoos-spa-ui` · `mcp-ai-wpoos-git-ops`
**Implementation plan:** [`174-polyglot-boundary-and-cross-language-sdk-implementation-plan.md`](./174-polyglot-boundary-and-cross-language-sdk-implementation-plan.md) — carries the licensing doctrine, the eight-artefact relicence checklist, and the phase-by-phase execution detail.

---

## 0. Decision Record

### 0.1 Decisions taken in this proposal

| # | Decision | Consequence |
|---|---|---|
| D-1 | **The core does not move to TypeScript or Python.** `lib/core/` stays PHP, stays dependency-free, stays MIT. | No port. No second engine. §6 records why the alternatives lose. |
| D-2 | **A language "adapter" for the core is not a thing that can exist.** Hexagonal adapters are in-process implementations of PHP interfaces. TypeScript and Python can only be *clients*, *gateways*, or *sidecars*. | §2.1. The vocabulary is fixed here so the next three proposals do not re-litigate it. |
| D-3 | **The shared kernel across languages is data, not code** — the MCP wire contract plus a shared conformance vector set. | Matches the polyglot-Shared-Kernel rule (§3.6). Nothing is compiled twice. |
| D-4 | **One first-party MCP client package** — `@nvdigitalsolutions/nvoos-mcp-client` — extracted from `addons/nvoos-astro-bridge/src/lib/mcp-client.ts` and generalised. | Four hand-rolled client surfaces collapse to one. §4.2 G-1. |
| D-5 | **Types are generated from `tools/list`, never hand-written**, and generated output is a reviewed CI artifact with a drift gate. | §3.5. `nvoos-types` keeps its hand-written editor types; the wire types become generated. |
| D-6 | **Generation is assistant-scoped, not global.** No package ships types for ~1,692 tools. | §3.1 + 066. The catalog is already past the Codex ceiling (§3.7 F-5). |
| D-7 | **The official MCP SDK is permitted in boundary artifacts and forbidden in `lib/core/`.** If adopted, it must be v2 (`@modelcontextprotocol/server` + `@modelcontextprotocol/client`), never v1.x. | §3.2. v1.x is a maintenance line capped at `2025-11-25`; `2026-07-28` is explicitly not planned for it. |
| D-8 | **TypeScript may author tools** — a tool-pack `McpServer` whose tools are its own, not an upstream package's. This is the one capability no TS surface has today. | §5.4. Ships with `server.json` + `mcpName` per §3.4. |
| D-9 | **Python is for sidecars and model work, not orchestration.** A Python client exists for parity and for the Model Foundry, not as a second engine. | §5.5, following 067 and the `MjmlCompilerInterface` precedent (§3.6). |
| D-10 | **The client package is MIT — and no relicensing is required.** `docs-scopes.json` already declares `ts:packages` → MIT, 24 of 25 packages ship MIT, and `addons/nvoos-astro-bridge/src/LICENSE` is **already** "MIT License — `src/` only", which is exactly the directory the client lives in. | §4.2 G-6; implementation plan L-1. The extraction is MIT → MIT. Phase 1 is a move, not a reimplementation. |
| D-11 | **`nvoos-mcp-bridge` stays a relay.** It is not merged into the client. Relay and client are different products with different bins and different audiences. | §4.1. Merging them would break the `npx -y` contract in 054. |
| D-12 | **Proposal number 174** — 173 is the highest existing entry (`173-use-cases-database-toolkit-doc-enhancement-proposal.md`). | Verified by directory listing. |

### 0.2 Open questions for the owner

| # | Question | Recommendation | Gates |
|---|---|---|---|
| OQ-1 | ~~**Licence for `nvoos-mcp-client`** — MIT or GPL-3.0-or-later?~~ | **RESOLVED — MIT, by existing repository facts, not by a new decision.** `.github/docs-scopes.json` declares `ts:packages` → `fallback: MIT`; 24 of 25 packages are MIT; the source file's own `src/LICENSE` is MIT. See implementation plan L-1. | — |
| OQ-2 | **Own the wire, or depend on SDK v2?** | **Own the wire for `tools/call`/`tools/list`; allow SDK v2 behind an optional adapter.** The hand-rolled path is already proven and 84 lines; the SDK brings MRTR and auth machinery we will eventually want, but not as a hard dependency. | Phase 1 |
| OQ-3 | **Python now or after TypeScript?** | **After.** Ship TS client + vectors first; Python reuses the vectors, so it is cheap only once they exist. | Phase 4 |
| OQ-4 | **Should the tool-pack ship on the official MCP Registry?** | **Yes**, reusing 061's pipeline and the `mcpName` proof `nvoos-mcp-bridge` already carries. | Phase 3 |
| OQ-5 | ~~**Is `nvoos-astro-bridge` `src/` MIT?**~~ | **RESOLVED — yes.** `addons/nvoos-astro-bridge/src/LICENSE` reads "MIT License — Astro CMS admin SPA (`src/` only)". Phase 1.1 is a **move**, not a reimplementation. One fix required when moving: drop the "(`src/` only)" parenthetical, because in the extracted package the whole tree is the licence scope. | — |

---

## 1. Executive Summary

The question that produced this proposal was: *should we build a Python/TypeScript adapter for the core, or convert the core to Python/TypeScript?*

The answer is neither, and the repository already contains the proof. The core is PHP, 1,062 files and 214,852 lines with 686 tools and 123 domain contracts, and it depends on nothing but PHP itself. It is hosted by three in-process PHP adapters (WordPress, Laravel, Craft). Every non-PHP surface in this estate — two JavaScript MCP gateways, a TypeScript MCP client embedded in the Astro Bridge, a TypeScript stdio relay on npm, twenty-five npm packages — reaches the engine over the wire, not through the engine's internals. **The adapters already exist, in three languages. What does not exist is the contract as a first-class artifact.**

That is the gap this proposal closes. It is a coherence proposal, not a capability proposal. The capability is in production; the duplication, licence ambiguity, protocol-version drift, and missing type-generation are what remain.

Four tiers, no conversion:

1. **`@nvdigitalsolutions/nvoos-mcp-client`** — the one first-party MCP Streamable HTTP client, generalised from an 84-line file that already gets the hard parts right and is already pinned by conformance tests.
2. **`@nvdigitalsolutions/nvoos-tool-types`** — generated from `tools/list`, assistant-scoped, with a CI drift gate.
3. **A TypeScript tool pack** — the first TS surface that *authors* tools rather than proxying or consuming them.
4. **A Python client** — parity for the Model Foundry and for researchers, built on the same conformance vectors.

Across all four, the shared kernel is a **JSON vector set**, not shared code. That is the only form a polyglot shared kernel can safely take, and it is what makes the whole thing testable three times without being written three times.

---

## 2. Problem Statement

### 2.1 The vocabulary problem (this is where the original question goes wrong)

In hexagonal architecture, an *adapter* is an in-process implementation of a port — a class that satisfies `SettingsStoreInterface` inside the same runtime as the application. That is why `lib/wordpress-adapter`, `lib/laravel-adapter`, and `lib/craft-adapter` are adapters: all three are PHP, so all three can `implements`.

TypeScript and Python cannot implement a PHP interface in-process. Therefore:

> **There is no such thing as a "Python adapter for the core."** A non-PHP language can only be (a) a **client** of the engine, (b) a **gateway/proxy** in front of it, or (c) a **sidecar** that a PHP port delegates to.

Every option in the original question collapses into one of those three, and each of them already has a working precedent in this repository (§4.1). Naming them correctly is not pedantry — it decides whether the deliverable is a package or a rewrite.

### 2.2 What converting the core would cost

| Metric | Value | Source |
|---|---|---|
| PHP files in `lib/core/src` | 1,062 | `find … -name '*.php' \| wc -l` |
| Lines | 214,852 | `find … -print0 \| xargs -0 cat \| wc -l` |
| Concrete tools | 686 | `find …/src/Tool -name '*Tool.php' \| wc -l` |
| Domain contracts | 123 | `src/Domain/Contract/` |
| Runtime dependencies | zero (`php: ^8.2` only) | `lib/core/composer.json` |
| Working in-process adapters | 3 | `lib/` |
| Orchestrator alone | `ChatOrchestrator` 2,685 · `ProviderRouter` 902 · `ToolRegistry` 520 | `wc -l` |

A faithful port is not translation; it is re-deriving every tool's two-gate sanitisation, every guard, every error envelope, and the 89 recurring failure classes catalogued in the test-suite skill. Conventional estimates for behaviour parity land at 1.5–3× the original effort. And it buys nothing where it matters: the flagship deployment target is a WordPress plugin, which is PHP, and will be PHP for the life of the product. A conversion produces two engines and one truth problem.

### 2.3 What the estate already does instead

```mermaid
flowchart TB
    subgraph consumers [Consumers — any language]
        TS[TS client<br/>astro-bridge]
        PY[Python client<br/>proposed]
        ED[Editors · Zed · Claude · Cursor<br/>nvoos-mcp-bridge stdio relay]
    end
    subgraph boundary [Boundary — JS/TS]
        GW[mcp-gateway<br/>fan-out · policy · quota]
        MGW[mcp-wordpress-gateway<br/>3rd-party ecosystem adapter]
        TP[tool pack<br/>proposed — authors tools]
    end
    subgraph engine [Engine — PHP]
        CORE[lib/core<br/>686 tools · orchestrator]
        ADP[WordPress · Laravel · Craft<br/>in-process adapters]
    end
    TS --> GW
    PY --> GW
    ED --> CORE
    GW --> CORE
    MGW --> CORE
    TP --> CORE
    CORE --> ADP
```

Every arrow across a language boundary is HTTP/JSON-RPC. Not one is a shared build artifact. That is the architecture working as designed.

---

## 3. Industry Standards Review

Research performed 2026-11-30. Sources in §12. Claims labelled **[verified]** were confirmed against the primary source; **[inferred]** means reasoning from a verified fact.

### 3.1 MCP `2026-07-28`: what a client must now do

**[verified]** The spec made MCP stateless at the protocol layer. Concretely:

| Change | What it means for a client |
|---|---|
| Protocol-level sessions removed; `Mcp-Session-Id` gone from Streamable HTTP | No session to hold. Every call is independent. |
| `Mcp-Method` required on **every** request | Header must be set unconditionally. |
| `Mcp-Name` required for `tools/call`, `resources/read`, `prompts/get` | Tool name now appears in the header, the JSON-RPC `params.name`, and the body `name`. |
| `params._meta` envelope (`io.modelcontextprotocol/protocolVersion`, `clientCapabilities`) | Per-request capability declaration replaces per-connection negotiation. |
| List endpoints no longer vary per-connection | Catalog reads must be *parameterised*, not *sessioned*. |
| MRTR (SEP-2322): `resultType: "input_required"` + `inputResponses` | A client that does not implement MRTR cannot complete a multi-round-trip tool call. |
| Authorization hardening: RFC 9207 `iss` validation, SEP-2352 credential isolation, SEP-2350 scope step-up | Auth is no longer "attach a bearer token". |

**[verified]** The transport spec itself states: *"Clients must ensure they handle backwards compatibility correctly."* Backwards compatibility is a client responsibility, not a server courtesy.

**Read against the estate:** the Astro Bridge client already does the headers, the `_meta` envelope, the UUID id, and `structuredContent`-first parsing (§4.1). It does **not** implement MRTR, `tools/list`, pagination, or `outputSchema` validation. Those three omissions are the content of Tier 1.

### 3.2 The SDK line split is a hard fork, not a version bump

**[verified]** `2026-07-28` forced a major-version bump in both official SDKs. For TypeScript:

- `@modelcontextprotocol/sdk` **1.32.x is a v1 maintenance line** implementing the spec only up to `2025-11-25`.
- **`2026-07-28` support is explicitly not planned for v1.x.** It ships in **v2**, as separate packages: `@modelcontextprotocol/server` and `@modelcontextprotocol/client`.
- v2's HTTP entry, `createMcpHandler(factory)`, serves `2026-07-28` per request and — with the default `legacy: 'stateless'` — also serves 2025-era traffic through the same idiom.

**[verified]** Tier-1 SDKs: TypeScript, Python, Go, and C# shipped `2026-07-28` on spec day. Go kept its module path rather than a v2 line; Rust is Tier 2 and in beta.

**Read against the estate:** `addons/mcp-wordpress-gateway` pins `@modelcontextprotocol/sdk` **1.32.0**. It is therefore **permanently capped at `2025-11-25`** and cannot reach `2026-07-28` without moving to v2 packages. That is acceptable for a third-party ecosystem adapter (§4.3) — but it means the official SDK is a *dead end* for any first-party surface that intends to speak the current dialect. This is the basis for D-7.

### 3.3 Structured output is normative, and clients should validate

**[verified]** If a tool declares `outputSchema`, servers **MUST** return conforming `structuredContent`, and clients **SHOULD** validate it. `structuredContent` may be any JSON value conforming to the schema. **[verified]** An array-valued `outputSchema`/`structuredContent` is valid only in `2026-07-28`.

**[verified]** Practical guidance from the tool-design literature: use structured output when clients or downstream code need stable fields and predictable types; use prose when the result is prose.

**Read against the estate:** `includes/class-wp-mcp-ai-rest-mcp-methods.php` declares `outputSchema` for exactly one tool (`nvoos_get_profile`) and attaches matching `structuredContent` — an explicit fix recorded in 066. The Astro Bridge client **prefers** `structuredContent` but does not **validate** it against `outputSchema`. That is the "SHOULD" left undone, and it is cheap to close once types are generated (Tier 2).

### 3.4 Registry publishing has an ownership-proof protocol

**[verified]** The official registry authenticates namespaces and verifies package ownership. Names are reverse-DNS (`io.github.<user>/<server>`), tied to a verified GitHub account or a DNS/HTTP challenge.

**[verified]** Ownership proof lives *in the package the record points to*: an `mcpName` field in `package.json` for npm, an `mcp-name:` README line for PyPI/NuGet/Cargo, a label for container images. Publishing is `mcp-publisher publish`; `POST /v0.1/validate` validates a `server.json` without publishing.

**[verified]** `server.json` declares `registryType`, `registryBaseUrl`, `identifier`, `version`, `runtimeHint`, `transport`, and `environmentVariables` with `isRequired` / `isSecret` / `default`.

**[verified]** Distinguish three independent version lines that are easy to conflate: the **MCP protocol revision** (`2026-07-28`), the **registry record schema** (currently `server.schema.json` at `2025-12-11`), and the **package version**. `nvoos-mcp-bridge`'s record correctly carries `"$schema": ".../schemas/2025-12-11/server.schema.json"` alongside a `0.1.0-alpha.*` package version. A future bump of the protocol does not imply a registry-schema bump, and vice versa.

**Read against the estate:** `packages/nvoos-mcp-bridge/server.json` implements this shape and `package.json` carries `mcpName: "io.github.nvdigitalsolutions/nvoos-mcp-bridge"`, and the record is **live and `active`**. The pattern is not merely correct — it is proven in production for two different transports (`stdio` for the bridge, `streamable-http` for the gateway). Tier 3 reuses it verbatim.

### 3.5 Contract-first code generation: schema as the middle layer

**[verified]** Recurring findings across the JSON-to-code literature:

- **"The type and the validator can't drift apart because they're literally the same object"** — single-source runtime validation (Zod / TypeBox deriving JSON Schema) beats separate hand-written types.
- **Treat generated files as reproducible artifacts**: review their diffs, keep them in the repo, gate the build on drift.
- **Keep the generator separate from the runtime.** The generator can live in a codegen package; the client runtime (transport, retries, auth) is hand-written and imported by generated code.
- **Validate at runtime too.** Compile-time types are not enough; an API can return shapes that do not match its schema. Drift should fail loudly at the boundary, not silently deep in the caller.
- **Enums, discriminated unions, and nullability are where drift hurts most.**
- **Type generation catches structural mismatch at compile time; contract testing catches behavioural mismatch at runtime.** You need both.

**Read against the estate:** `nvoos-types` is a 390-line hand-written `index.d.ts` with **no runtime JS** (its `exports` map resolves `.` to `./dist/index.d.ts` only). Its `ToolDefinition` carries a `risk: ToolRiskLevel` field — a *local* concept, not the wire shape (`name`, `description`, `inputSchema`, `outputSchema`, `annotations`, `_meta`). So the estate has hand-written types for its own client concerns and **no types for the protocol at all**.

### 3.6 A polyglot shared kernel must be language-agnostic

**[verified]** The cleanest statement of the rule, from the explicit-architecture literature:

> "If we have a polyglot system … the Shared Kernel needs to be **language agnostic** so that it can be understood by all components, whatever the language they have been written in."

**[verified]** The anti-corruption layer is the companion pattern: a translation boundary that protects a bounded context's model from an external system's model, so its concepts and quirks do not leak in.

**[verified]** Shared-kernel management guidance: it should be **as minimal as possible**, because every change affects all components; breaking it apart is painful but sometimes necessary for long-term autonomy.

**Read against the estate:** `lib/core` is a shared kernel *within PHP*. It is not, and cannot be, the shared kernel across PHP/TS/Python. The only artifact that can be is the **wire contract + its vectors**. This is D-3, and it is the load-bearing decision in the whole proposal.

**Precedent inside this repo:** `MjmlCompilerInterface` is documented as "only runtimes with a JS engine or MJML sidecar implement it." Cross-language work already enters as a *port implemented on the far side of a boundary*. The proposal generalises a pattern the codebase chose years ago.

### 3.7 Client-side ceilings are a real constraint on codegen

From 066's quirk matrix **[repo-verified]**:

| Constraint | Value |
|---|---|
| Tools exposed on one unscoped `tools/list` | ~1,692 |
| Codex ceiling per server | 2,048 tools |
| Codex per-server schema compaction budget | ~20 KB, drops required nested fields |
| Claude Code failure mode | one tool without a root `type` drops the **whole server** |

**[inferred]** Therefore a "generate types for every tool" package is not merely large, it is *unusable* by at least two major clients. Generation must be **assistant-scoped** — which aligns with the `2026-07-28` rule that list endpoints no longer vary per connection: the scope becomes an explicit parameter rather than session state. Two independent constraints pointing at the same design is a good sign.

### 3.8 npm distribution practice

**[verified]** Current expectations for a published library:

- An `exports` map is **required** for correct dual ESM/CJS consumption; order `types` → `import`/`require` → `default`.
- `npm publish --provenance` in a supported CI provider cryptographically links the package to its repository, workflow, and commit. Classic automation tokens are deprecated; use granular access tokens with minimum scope.
- **Changesets** for versioning and changelog generation.
- `Are The Types Wrong` (`attw`) to catch type-resolution errors before publishing.
- `npm deprecate` for a bad version rather than unpublishing.

**Read against the estate:** `nvoos-api` exports `types` + `import` + `default` — **ESM-only, no `require`**. There is **no `.changeset/` directory**, so 25 packages are versioned by hand. `nvoos-mcp-bridge` is a **GPL** package on a public registry (§4.2 G-6).

### 3.9 Python distribution practice

**[verified]** PEP 517/518 (build system) and PEP 621 (`[project]` table for name, version, dependencies, Python requirement, entry points, licence, classifiers) are the modern baseline, supported by all major backends. **Trusted Publishing (OIDC)** from CI replaces long-lived API tokens; `uv` supports it natively. A clean `src/` layout is the norm.

**Read against the estate:** there is no Python packaging, no `pyproject.toml`, and no Python client anywhere. 067 proposes a Python **train worker** sidecar for the Corpus Foundry — model work, not orchestration — which is exactly the right use of the language per D-9.

### 3.10 Standards → implications

| Standard finding | Implication for this repo | Decision |
|---|---|---|
| `2026-07-28` requires `Mcp-Method`, `Mcp-Name`, `_meta`; sessions gone | One client implementation, one header set, tested once | D-4 |
| v1.x SDK capped at `2025-11-25`; current dialect is v2-only | Never adopt SDK v1 for a first-party surface; v2 optional behind an adapter | D-7 |
| `outputSchema` ⇒ conforming `structuredContent`; clients SHOULD validate | Types must be generated from `outputSchema`; validation at the boundary | D-5 |
| Registry verifies namespace + package ownership (`mcpName`) | Tool pack ships `server.json` like `nvoos-mcp-bridge` | D-8 |
| Generated code = reviewed artifact + drift gate | CI gate on regenerated types and on the `server.json` version | D-5 |
| Polyglot shared kernel must be language-agnostic | Contract + vectors, not shared code | D-3 |
| Client ceilings (2,048 / 20 KB / root-type) | Assistant-scoped generation only | D-6 |
| Changesets + provenance are table stakes | Add `.changeset/` and `--provenance` before any public release | Phase 0 |

---

## 4. Current State (verified)

### 4.1 What exists

**Engine — PHP, in-process hosts.**

| Asset | Evidence |
|---|---|
| `lib/core` — 686 tools, 123 contracts, zero deps, MIT | `lib/core/README.md`, `composer.json` |
| WordPress / Laravel / Craft adapters | `lib/*-adapter/src/Adapter/` |
| WordPress-free core enforced | `bin/check-domain-purity.php` |
| MCP server surface | `includes/class-wp-mcp-ai-rest-mcp-methods.php`, endpoint `/wp-json/mcp-ai/v1/mcp` |

**Boundary — JavaScript.**

| Asset | Role | Dialect | Owns tools? |
|---|---|---|---|
| `addons/mcp-gateway` v0.3.2 | Fan-out proxy, policy, quota, trace, audit, health, dry-run | `2026-07-28` (hand-rolled JSON-RPC) | **No** |
| `addons/mcp-wordpress-gateway` v0.1.0 | Third-party ecosystem adapter (`mcp-wordpress` 3.3.36, 71 tools) | `2025-11-25` (SDK 1.32.0) | **No** |
| `packages/nvoos-mcp-bridge` v0.1.0-alpha.5 | Zero-dependency stdio↔HTTP relay, 3 bins, GPL-3.0-or-later, `mcpName` + `server.json` | Forwards whatever the site speaks | **No** |

**Published distribution state — verified live 2026-11-30** (registry API + npm registry, not inference):

| Surface | Public package | Official MCP Registry |
|---|---|---|
| `nvoos-mcp-bridge` | `@nvdigitalsolutions/nvoos-mcp-bridge` **0.1.0-alpha.5**, published **2026-10-31**, `publishConfig.access: public` | `io.github.nvdigitalsolutions/nvoos-mcp-bridge` — **active**, `isLatest: true`, published **2026-10-08** |
| `addons/mcp-gateway` | — (remote server, not a package) | `io.github.nvdigitalsolutions/nvoos-mcp-gateway` — **active**, `isLatest: true` at **0.3.1**, published **2026-11-04**, remote `https://mcp.nvoos.pro/mcp`, `Authorization: Bearer <key>` |

Two consequences for this proposal. First, 054's problem statement ("the publish target is GitHub Packages, which breaks `npx -y`") is **resolved and shipped** — the bridge is on public npm with provenance-grade metadata. Second, **both first-party MCP surfaces are already registry-listed**, so Tier 3's registry publication (§7 Phase 3.7) is a *repeat of a working recipe*, not a new capability. That lowers the risk on the one tier that most resembles 061's pending scope.

**Consumers — TypeScript.**

| Asset | Role | Dialect |
|---|---|---|
| `addons/nvoos-astro-bridge/src/lib/mcp-client.ts` (84 lines) | Streamable HTTP client: SEP-2243 headers, `_meta`, UUID id, `structuredContent` → `content[0].text` fallback, 401 fail-closed | `2026-07-28`, hardcoded |
| `addons/nvoos-astro-bridge/src/lib/__tests__/mcp-client.test.ts` | Wire-shape conformance: exact header set, `_meta` shape, name mirroring | — |
| `packages/nvoos-api` v0.1.0-alpha.4 | Typed REST client, endpoint builders, auth headers, zero deps, ESM-only | REST only |
| `packages/nvoos-types` v0.1.0-alpha.3 | 390-line `index.d.ts`, **types only, no runtime**, zero deps | No MCP protocol types |
| `packages/*` (25 packages) | Utilities across storage, markdown, SSE, audio, LLM workers. **24 MIT + 1 GPL-3.0-or-later** (`nvoos-mcp-bridge`, byte-synced from GPL `bin/`); `.github/docs-scopes.json` declares `ts:packages` → MIT | — |

### 4.2 What is missing — the gap list

| # | Gap | Evidence | Consequence |
|---|---|---|---|
| G-1 | **No first-party MCP client package.** The only real client is private, same-origin, `tools/call`-only. | `mcp-client.ts` hardcodes `/mcp`, sets no `credentials`, has no `tools/list` | Every new consumer re-implements the wire (already happening: 3 hand-rolled implementations) |
| G-2 | **No MCP protocol types anywhere.** | `nvoos-types` has 3 incidental `mcp` mentions; no `tools/list` shape, no `ToolAnnotations`, no `CallToolResult`, no MRTR | Every consumer types the wire by hand or not at all |
| G-3 | **No schema→type generation.** | `nvoos-types` `ToolDefinition` has `risk: ToolRiskLevel` — a local concept, not the wire shape | Types drift from the server silently; no compile-time protection |
| G-4 | **No shared conformance suite.** | Three client implementations, three test files, no shared vectors | A fix to one does not protect the others |
| G-5 | **Catalog scale already at client ceilings.** | 066: ~1,692 tools on one `tools/list`; Codex cap 2,048, ~20 KB budget | Naive codegen is unusable; must be assistant-scoped |
| G-6 | **Licence inconsistency on the boundary, unenforced.** `lib/core` MIT · `lib/forms-core` MIT · `lib/craft-adapter` MIT · `lib/wordpress-adapter` GPL · `lib/laravel-adapter` proprietary · `packages/*` **MIT × 24 + GPL × 1** · `nvoos-astro-bridge` proprietary PHP + **MIT `src/`**. The body of the npm estate is MIT by manifest; `nvoos-mcp-bridge` is a deliberate GPL derivative (byte-synced from GPL `bin/`) with no written reason. | `composer.json`, `package.json`, `.github/docs-scopes.json`, `src/LICENSE`, `check-license-boundary.sh` | Not a decision problem — a **documentation and enforcement** problem: `packages/` is absent from `bin/check-license-boundary.sh` entirely, so the outlier is invisible and the `package.json` `license` field is never cross-checked. Implementation plan L-2, L-3, L-9. |
| G-7 | **Version drift between package and registry record — confirmed in production.** | Registry record for `io.github.nvdigitalsolutions/nvoos-mcp-bridge` says **`0.1.0-alpha.4`**; npm serves **`0.1.0-alpha.5`** (published 2026-10-31). `server.json` in-tree still says `alpha.4`. | Anyone discovering the bridge through the official registry is pinned one release behind npm. This is a live defect on a public channel, not a hypothetical. |
| G-8 | **Official SDK v1 is a dead end.** | `mcp-wordpress-gateway` pins `1.32.0`; 2026-07-28 is v2-only | Any surface adopting the SDK must go to v2 or stay on a frozen dialect |
| G-9 | **Types without runtime validation.** | `nvoos-types` exports only `.d.ts` | "Generated types without runtime validation silently drift" (§3.5) |
| G-10 | **No manual-release automation.** | No `.changeset/` | 25 packages versioned by hand; provenance not evident |
| G-11 | **No Python anything.** | No `pyproject.toml` in the tree | Model Foundry (067) and research consumers have no supported path |
| G-12 | **No TS surface authors tools.** Both gateways and the relay forward someone else's catalog | `gateway-server.js` registers *upstream* tools | TS authors are second-class; every new tool must be PHP |

### 4.3 Finding F-1: the third-party adapter is not a dialect problem

`mcp-wordpress-gateway` wraps `mcp-wordpress` 3.3.36 (MIT, third-party, stdio-only upstream). Its `2025-11-25` posture is whatever that upstream/SDK pair negotiates — an **integration fact, not a first-party decision**. The `1.32.0` vs `1.30.1` discrepancy between its `package.json` and README is a doc nit inside an example.

The two **first-party** surfaces (`mcp-gateway`, `nvoos-astro-bridge`) both declare `2026-07-28`. **There is no dialect fork to resolve.** What remains is consolidation (G-1, G-4) and a decision on the SDK dependency (D-7).

### 4.4 Finding F-2: the distribution track is shipped but still recorded as pending

The registry lookup also settles a bookkeeping question. Proposal 055 records `addons/mcp-gateway` as **🔮 PENDING**, and 054 records the npx bridge as pending. Live state:

| Artifact | Documented status | Actual status |
|---|---|---|
| `nvoos-mcp-bridge` on public npm | PENDING (054) | **published**, `0.1.0-alpha.5`, 2026-10-31, `access: public` |
| `nvoos-mcp-bridge` in the official registry | — | **active**, 2026-10-08 |
| `nvoos-mcp-gateway` in the official registry | PENDING (055) | **active**, `isLatest` at `0.3.1`, 2026-11-04 |
| `addons/mcp-gateway` local `package.json` | — | `0.3.2` — **one version ahead of the published record** |

Two implications, both favourable to this proposal and both worth correcting in the source documents:

1. **The publish recipe works end to end**, for a `stdio` package and for a `streamable-http` remote. Tier 3 inherits a proven path rather than 061's open scope.
2. **The gap is verification, not capability.** Nobody noticed that the bridge's registry record had gone stale (G-7) or that two proposals describe shipped work as pending. That is precisely the failure mode a version-equality gate in CI prevents — and it is why Phase 0.3 is sequenced ahead of every build phase.

---

## 5. Proposed Solution

### 5.1 The tier model

| Tier | Artifact | Language | Owns | Replaces |
|---|---|---|---|---|
| 0 | Decision + conformance vectors | JSON | The contract | — |
| A | `@nvdigitalsolutions/nvoos-mcp-client` | TS | The wire | `mcp-client.ts` (private), duplicated ad-hoc clients |
| B | `@nvdigitalsolutions/nvoos-tool-types` | TS (generated) | Typed tool surface | hand-written wire types |
| C | `@nvdigitalsolutions/nvoos-tool-pack` | TS | **Tools** | nothing — new capability |
| D | `nvoos-mcp-client` (PyPI) | Python | The wire, again | nothing — new capability |

`lib/core` appears in none of these rows. That is the point.

### 5.2 Tier A — `nvoos-mcp-client`

**Starting point, not a greenfield build.** `addons/nvoos-astro-bridge/src/lib/mcp-client.ts` is 84 lines that already solves the dialect, headers, `_meta`, id generation, result unwrapping, and 401 semantics — and it is already pinned by a handshake conformance test. Tier A is that file, generalised.

Surface:

```ts
export interface McpClientOptions {
  baseUrl: string;                    // required; removes the hardcoded '/mcp'
  fetch?: typeof fetch;               // injectable for tests and non-browser runtimes
  protocolVersion?: string;           // default '2026-07-28'
  credentials?: RequestCredentials;   // default 'same-origin'
  headers?: Record<string, string>;   // auth injected here, never guessed
}

export interface McpClient {
  listTools(opts?: { cursor?: string; scope?: string }): Promise<ToolPage>;
  callTool<T = unknown>(name: string, args?: object): Promise<ToolResult<T>>;
  initialize?(): Promise<ServerCapabilities>;   // optional: stateless servers need not answer
}
```

Additions over the current file, each traceable to a standard in §3:

| Addition | Why | Standard |
|---|---|---|
| `baseUrl` parameter | Current file is same-origin only | G-1 |
| `tools/list` + `nextCursor` pagination | No discovery today; catalog is the input to Tier B | §3.1 |
| `resultType: "input_required"` handling | MRTR is a client capability; today a multi-round-trip call fails opaquely | §3.1 |
| `outputSchema` validation hook | Spec says clients SHOULD validate | §3.3 |
| Typed error taxonomy (`AuthError`, `ProtocolError`, `ToolError`) | 401 is currently a string | §3.1 |
| Optional SDK-v2 adapter | Allows MRTR/auth machinery without a hard dep | D-7 |

**Deliberately not included:** retries, queues, caching policy, UI. `nvoos-http-client` and `nvoos-sse-client` already own those concerns; the client composes them rather than duplicating them.

### 5.3 Tier B — `nvoos-tool-types`

**Input:** a `tools/list` payload for a named assistant scope.
**Output:** a `.d.ts` module with `ToolName` union, per-tool `Args` / `Result` types derived from `inputSchema` / `outputSchema`, plus a Zod (or TypeBox) validator pair so type and validator cannot drift (§3.5).

Rules:

1. **Assistant-scoped.** `nvoos-tool-types <assistant>` emits a bounded module. No global catalog (§3.7, D-6).
2. **Generated is a committed artifact.** Regeneration in CI; a diff fails the build.
3. **Enums, unions, and nullability get explicit tests** — the documented drift hotspots.
4. **Missing `outputSchema` ⇒ `unknown`, never a guessed shape.** Half the estate's tools have no `outputSchema`; guessing would be worse than `unknown`.
5. **Runtime validators are generated, not optional.** Addresses G-9.

`nvoos-types` is untouched: it remains the hand-written package for *editor* concerns. Tier B produces *wire* types. Two packages, two purposes, named clearly.

### 5.4 Tier C — a tool pack that authors tools

The structural difference from `mcp-wordpress-gateway` is one line: **no upstream import.**

```js
// What both existing gateways do:
import { ToolRegistry } from 'mcp-wordpress/dist/server/ToolRegistry.js';
const registry = new ToolRegistry( server, clients );   // stamps someone else's tools

// What the pack does:
server.registerTool( 'ts_screenshot_diff', { /* own schema */ }, ownHandler );
```

Reuse from `mcp-wordpress-gateway`: `McpServer` + `StreamableHTTPServerTransport`, stateless serving, `X-MCP-Token` timing-safe auth, registration-time policy, `/healthz`, the `node --test` suite shape, and the Velocity deploy flow. Drop: the `mcp-wordpress` dependency, the deep `dist/` imports, the pin gate.

Reuse from `nvoos-mcp-bridge`: `mcpName` ownership proof, `server.json` shape, `files` allowlist, `engines`, zero dependencies, byte-sync discipline.

Candidate first tools are the ones that are *genuinely better in TS than PHP*: DOM/browser automation, screenshot diffing, `crypto.subtle` primitives, WASM compute. Not a re-implementation of PHP tools — that is how you get two sources of truth.

### 5.5 Tier D — Python, for parity and model work

Two distinct Python products, only one of which is in this proposal's scope:

| Product | Scope | Rationale |
|---|---|---|
| `nvoos-mcp-client` (PyPI) | **In scope.** Port of Tier A against the shared vectors. | Parity for researchers; proves the vectors are language-neutral |
| Corpus Foundry train worker | **Out of scope** — 067 owns it. | Model work belongs in Python (D-9); it is a *sidecar behind a PHP port*, exactly like `MjmlCompilerInterface` |

The Python client is cheap *only because* the TS client runs first: it consumes the vectors, not the TypeScript. Implementing it first would force the contract to be discovered twice.

### 5.6 The conformance vectors — the real shared kernel

A single JSON fixture set, versioned with the spec, consumed by TS, Python, and a PHP guard test:

```jsonc
// conformance/2026-07-28/vectors.json  (illustrative)
{
  "dialect": "2026-07-28",
  "vectors": [
    { "id": "headers-tools-call",
      "request":  { "tool": "tokens_get", "args": {} },
      "expect":   { "headers": { "MCP-Protocol-Version": "2026-07-28",
                                 "Mcp-Method": "tools/call",
                                 "Mcp-Name": "tokens_get" } } },
    { "id": "meta-envelope",   "expect": { "params._meta": [ /* … */ ] } },
    { "id": "structured-first",
      "response": { "structuredContent": { "ok": true }, "content": [{ "text": "{}" }] },
      "expect":   { "parsed": { "ok": true } } },
    { "id": "unauthorized",    "response": { "status": 401 },
      "expect":   { "error": "AuthError" } },
    { "id": "mrtr-input-required",
      "response": { "resultType": "input_required", "requests": [ /* … */ ] },
      "expect":   { "outcome": "continue" } }
  ]
}
```

This is D-3 made concrete, and it is the answer to "how do we share code across three languages without writing it three times": **you share the vectors.**

---

## 6. Alternatives Considered

| Option | What it is | Verdict |
|---|---|---|
| **A. Convert the core to TypeScript** | Rewrite 215k lines / 686 tools | **Rejected.** §2.2; the WP host pins PHP; produces two engines. Would only make sense as a *new product*, scoped and MCP-native, not a transliteration. |
| **B. Convert the core to Python** | Same, in Python | **Rejected.** Worse fit: the host is WordPress. Python's advantage here is model work, which §5.5 already routes to a sidecar. |
| **C. Re-implement the ports in TS/Python** | A parallel engine behind the same contract names | **Rejected.** "Adapter in disguise." Two cores, one truth problem, permanent. |
| **D. Adopt official SDK v2 everywhere** | Replace hand-rolled clients and gateways with `@modelcontextprotocol/server` / `client` | **Rejected as a mandate, allowed as an option.** v2 is the right long-term dependency for *boundary artifacts*, but `mcp-gateway`'s hand-rolled stateless proxy is already correct and smaller, and forcing the SDK into `lib/core` violates its zero-dependency property. |
| **E. Do nothing; keep per-app clients** | Status quo | **Rejected.** A 4th hand-rolled client is already queued (G-1); the duplication cost is compounding, and G-2/G-3 mean no consumer gets type safety. |
| **F. This proposal** | Own the contract; one client; generated types; TS tool pack; Python parity; shared vectors | **Chosen.** Each tier is independently shippable and independently useful. |

---

## 7. Implementation Plan

### Phase 0 — Decisions and guardrails (2–3 days)

> **Superseded in detail by the implementation plan's Phase 0**, which expands these five items into eight — adding the metadata-parity gate, the `packages/` boundary assertion, the manifest exception for the GPL bridge, and the licence matrix in `packages/README.md`. Execute from the plan, not from this table.

| # | Task | Output |
|---|---|---|
| 0.1 | Resolve OQ-1 (licence) and OQ-5 (`src/` licence) | Recorded in this proposal's §0.2 |
| 0.2 | Add `.changeset/` at repo root | Versioning for `packages/*` |
| 0.3 | Add a `server.json` ↔ `package.json` version-equality gate **and republish the bridge record** | Closes G-7 — a live channel defect today, not a future risk |
| 0.4 | Add `attw` + `exports` map check to the npm publish workflow | Closes part of G-10 |
| 0.5 | Confirm the two first-party surfaces both declare `2026-07-28` (F-1) | No dialect work |

**Exit:** licence decided; drift gate red on `nvoos-mcp-bridge` then green; nothing published.

### Phase 1 — Tier A, the client (5–8 days)

| # | Task |
|---|---|
| 1.1 | Lift `mcp-client.ts` into `packages/nvoos-mcp-client/` (move if OQ-5 is MIT, reimplement if not) |
| 1.2 | Parameterise `baseUrl`, `fetch`, `protocolVersion`, `credentials`, `headers` |
| 1.3 | Add `listTools` + cursor pagination; keep `callTool` behaviour byte-identical to today |
| 1.4 | Port the existing handshake test **unchanged** as the migration oracle — it must pass with zero edits |
| 1.5 | Add MRTR `input_required` branch, typed errors, `outputSchema` validation hook |
| 1.6 | Point `DesignView.tsx` at the package; delete the private client |
| 1.7 | Publish `0.1.0-alpha.6` with `--provenance`, MIT |
| 1.8 | Optional: SDK-v2 adapter behind a separate entry point (`/sdk-v2`) |

**Exit:** Astro Bridge consumes the package; its conformance test passes unmodified; `mcp-gateway` is the only surface still hand-rolling (deliberately — it is a server, not a client).

### Phase 2 — Tier B, generated types (6–10 days)

| # | Task |
|---|---|
| 2.1 | `tools/list` → JSON Schema extraction, assistant-scoped |
| 2.2 | Emit `.d.ts` + validators (Zod or TypeBox — validator and type from one source) |
| 2.3 | Enum / union / nullable handling with explicit fixtures (drift hotspots) |
| 2.4 | Missing `outputSchema` ⇒ `unknown`; assert in tests |
| 2.5 | CI drift gate: regenerate, diff, fail on change |
| 2.6 | Consume in `DesignView.tsx` to prove end-to-end |
| 2.7 | Document the scope parameter and the 066 ceilings it respects |

**Exit:** no hand-written wire type in the tree; a changed tool schema fails CI until the types are regenerated and reviewed.

### Phase 3 — Tier C, tool pack (5–7 days)

| # | Task |
|---|---|
| 3.1 | Scaffold `addons/mcp-tool-pack/` from `mcp-wordpress-gateway` minus the upstream dependency |
| 3.2 | Auth (`X-MCP-Token`, timing-safe, rotation window), `/healthz`, registration-time policy |
| 3.3 | 3–5 tools that are genuinely better in TS (browser/DOM, screenshot diff, `crypto.subtle`) |
| 3.4 | `server.json` + `mcpName`; `node --test` suite; zero runtime deps |
| 3.5 | Connect via Remote Sites → MCP Server; verify Discover Tools + per-assistant gating (041) |
| 3.6 | Velocity deploy + record the app (055 deploy flow) |
| 3.7 | Registry publish via 061's pipeline; verify listing |

**Exit:** a TS-authored tool is callable by an assistant, with no PHP change in the same PR.

### Phase 4 — Tier D, Python client (5–8 days, gated by OQ-3)

| # | Task |
|---|---|
| 4.1 | `pyproject.toml` (PEP 621), `src/` layout, `uv` |
| 4.2 | Port against the vectors, not against the TS source |
| 4.3 | Trusted Publishing (OIDC) to PyPI; `mcp-name:` README line if ever published to the registry |
| 4.4 | Shared vector runner in the repo CI |

**Exit:** identical vector suite green in TS **and** Python.

### Phase 5 — Consolidation and documentation (2–4 days)

| # | Task |
|---|---|
| 5.1 | Update `packages/README.md` tiers; add the two new packages |
| 5.2 | `.context/` entry + a `mcp-ai-wpoos-polyglot-boundary` skill |
| 5.3 | Cross-link 054/055/061/066/171 |
| 5.4 | Record the licence matrix (MIT / GPL / proprietary) and the rule that governs it |

---

## 8. Effort Estimation

| Phase | Days | Depends on |
|---|---|---|
| 0 — Decisions and guardrails | 2–3 | OQ-1, OQ-5 |
| 1 — Client | 5–8 | Phase 0 |
| 2 — Generated types | 6–10 | Phase 1 (`tools/list`) |
| 3 — Tool pack | 5–7 | independent of 1–2 (can run in parallel) |
| 4 — Python client | 5–8 | Phase 1 + vectors |
| 5 — Consolidation | 2–4 | Phases 1–4 |
| **Total** | **25–40 dev-days** | |

Compare: §2.2 puts a core conversion at 1.5–3× the original build of 214,852 lines. The two are not in the same order of magnitude, which is the whole argument.

---

## 9. Risks

| # | Risk | Likelihood | Mitigation |
|---|---|---|---|
| R-1 | **Spec churn** — the published roadmap targets `2027-03-30` | Medium | Vectors are versioned per dialect; the dialect is a parameter, not a constant (unlike today's hardcoded `'2026-07-28'`) |
| R-2 | **Licence contagion** — a GPL client cannot be consumed by the proprietary Astro Bridge | High if OQ-1 is deferred | Decide in Phase 0 (D-10); MIT is the only posture that works for all three consumers |
| R-3 | **Phantom types** — generated `.d.ts` with no runtime validation | Medium | Validators are generated alongside types (G-9); vectors assert runtime behaviour |
| R-4 | **Catalog size** — naive codegen produces an unusable module | High if D-6 is ignored | Assistant-scoped only; assert module size against the 066 ceilings |
| R-5 | **Four surfaces become five** | Medium | Phase 1 deletes the private client in the same PR that adds the package (1.6) |
| R-6 | **Registry drift** — `server.json` and `package.json` disagree | **Already happened** (G-7) | Phase 0.3 equality gate |
| R-7 | **SDK v2 migration trap** — adopting v1 because it "works" | Medium | D-7; document that v1.x is capped at `2025-11-25` |
| R-8 | **Over-reach** — the tool pack slowly reimplements PHP tools | Medium | Only tools that are *better* in TS (§5.4); a PHP tool with a TS twin is a defect |

---

## 10. Success Metrics

| Metric | Target | How measured |
|---|---|---|
| Hand-rolled client implementations | 3 → 1 | Grep for `Mcp-Method` header construction |
| Packages consuming the shared client | ≥ 3 (`astro-bridge`, tool pack, one external) | `package.json` dependency graph |
| Hand-written wire types in the tree | 0 | Grep for `inputSchema` / `structuredContent` type declarations outside generated output |
| Conformance vectors passing | TS **and** Python | CI matrix |
| Vector coverage | ≥ 6 vectors (headers, `_meta`, structured-first, 401, MRTR, pagination) | Fixture count |
| Core runtime dependencies | still 0 | `lib/core/composer.json` |
| PHP files changed per new TS tool | 0 | Tool-pack PR diff |
| Registry listing | live, ownership-verified | `mcp-publisher` output |
| Type/schema drift escaping CI | 0 | Drift gate failures post-merge |

---

## 11. Decision Required

**Two of the five are already resolved by repository facts**, so the blocking set is now three.

| # | Decision | Recommendation | Status | Blocks |
|---|---|---|---|---|
| **OQ-1** | Licence for `nvoos-mcp-client` | MIT | ✅ **RESOLVED** — `docs-scopes.json` (`ts:packages` → MIT), 24/25 packages MIT, source `src/LICENSE` already MIT. Plan L-1. | — |
| **OQ-5** | Is `addons/nvoos-astro-bridge/src/` MIT? | Yes | ✅ **RESOLVED** — `src/LICENSE`: "MIT License — `src/` only". Phase 1.1 is a move. | — |
| **OQ-2** | Own the wire vs depend on SDK v2 | Own for `tools/call` / `tools/list`; SDK v2 behind an optional `/sdk-v2` entry point | 🔮 Open | Phase 1.8 |
| **OQ-3** | Python before or after TypeScript | After — it consumes the vectors | 🔮 Open | Phase 4 |
| **OQ-4** | Publish the tool pack to the official registry | Yes, via 061 — and both first-party surfaces already prove the recipe | 🔮 Open | Phase 3.7 |

**Nothing blocks Phase 0.** Its eight items are decision-free: fix the stale registry record, add the metadata-parity gate, put `packages/` inside the licence boundary gate, add the `.changeset/` + provenance machinery. Start there while OQ-2…OQ-4 are settled.

**Licensing:** the doctrine, the nine recommendations (L-1…L-9), and the eight-artefact relicence checklist derived from last week's Laravel relicensing (#8483) live in the [implementation plan §1](./174-polyglot-boundary-and-cross-language-sdk-implementation-plan.md). The headline finding: **no relicensing is needed for this proposal at all** — the one licence change worth making is to stop the GPL outlier (`nvoos-mcp-bridge`) being *silently* inconsistent, by documenting the derivation and enforcing it in the gate.

---

## 12. References

**MCP specification**

1. *The 2026-07-28 Specification* — https://blog.modelcontextprotocol.io/posts/2026-07-28/
2. Change log, 2026-07-28 — https://modelcontextprotocol.io/specification/2026-07-28/changelog
3. Streamable HTTP transport, 2026-07-28 — https://github.com/modelcontextprotocol/modelcontextprotocol/blob/main/docs/specification/2026-07-28/basic/transports/streamable-http.mdx
4. Tools (`outputSchema`, `structuredContent`) — https://modelcontextprotocol.io/specification/2026-07-28/server/tools
5. *MCP Goes Stateless: What the 2026-07-28 Spec Changes and How to Migrate* — https://betterstack.com/community/guides/ai/mcp-stateless/

**SDK lines**

6. *Supporting protocol revision 2026-07-28* (TS SDK v2) — https://ts.sdk.modelcontextprotocol.io/v2/migration/support-2026-07-28
7. `modelcontextprotocol/typescript-sdk` (v2 packages) — https://github.com/modelcontextprotocol/typescript-sdk
8. *MCP 2026-07-28: what the stateless revision breaks* (v1.x capped at 2025-11-25) — https://opentools.ai/news/mcp-2026-07-28-what-the-stateless-revision-breaks-and-what-still-works-b9cbce994b
9. *MCP Versioning and Backward Compatibility* — https://chatforest.com/guides/mcp-versioning-backward-compatibility/

**Registry**

10. Official registry `server.json` requirements — https://github.com/modelcontextprotocol/registry/blob/main/docs/reference/server-json/official-registry-requirements.md
11. *The MCP Registry — about namespace authentication* — https://modelcontextprotocol.io/registry/about
12. *Publish an MCP Server to the MCP Registry* (ownership-proof artefacts) — https://mcp.tc/blog/publish-mcp-server-mcp-registry

**Architecture**

13. H. Graça, *DDD, Hexagonal, Onion, Clean, CQRS — polyglot Shared Kernel must be language agnostic* — https://herbertograca.com/2017/11/16/explicit-architecture-01-ddd-hexagonal-onion-clean-cqrs-how-i-put-it-all-together/
14. *The right boundary — Hexagonal Architecture* (anti-corruption layer) — https://jmgarridopaz.github.io/content/therightboundary.html
15. *Managing Shared Libraries in Hexagonal Architecture and DDD* — https://dev.to/devaaai/managing-shared-libraries-in-hexagonal-architecture-and-domain-driven-4oi6

**Codegen and contract testing**

16. *JSON-to-Code Generation: Contracts, Types, and Runtime Validation* — https://qubittool.com/blog/json-to-code-complete-guide
17. *From JSON to TypeScript: Five Ways to Stop Hand-Writing Interfaces* (type+validator as one object) — https://dev.to/helloashish99/from-json-to-typescript-five-ways-to-stop-hand-writing-interfaces-3bm5
18. *Contract-First API Development* (type gen vs contract testing) — https://letsbuildsolutions.com/blog/web-engineering/contract-first-api-development-with-openapi-schema-driven-validation-type-generation-and-client-sdk-automation-in-typescript/
19. *API Contract Testing* (provider-driven vs consumer-driven) — https://stevekinney.com/courses/enterprise-ui/api-contract-testing
20. *Contract Testing Tools: Pact vs Spring Cloud Contract* (Microcks conformance harness) — https://totalshiftleft.ai/blog/contract-testing-for-microservices
21. *MCP Tool Design Best Practices (2026)* — https://www.ajayk.sh/blog/mcp-tool-design-best-practices-2026/

**Distribution**

22. *Publishing an npm Package: Guide 2026* (exports map, provenance, changesets) — https://www.pkgpulse.com/guides/publishing-npm-package-complete-guide-2026
23. *Publishing ESM Packages* (`attw`, provenance attestation) — https://esmodules.com/publishing/
24. *The state of Python packaging in 2026* (PEP 517/621, uv) — https://repoforge.io/blog/posts/the-state-of-python-packaging-in-2026/

**Repository evidence**

25. `lib/core/README.md`, `lib/README.md` — engine shape, counts, licence
26. `addons/mcp-gateway/src/routes/mcp.js` — `PROTOCOL_VERSION = '2026-07-28'`, fan-out + prefixing
27. `addons/mcp-wordpress-gateway/{package.json,server.json,src/gateway-server.js,README.md}` — SDK pin, upstream wrapping
28. `addons/nvoos-astro-bridge/src/lib/mcp-client.ts` + `__tests__/mcp-client.test.ts` — the client and its oracle
29. `packages/nvoos-mcp-bridge/{package.json,server.json}` — registry shape and `mcpName`
30. `packages/nvoos-types/dist/index.d.ts`, `packages/nvoos-api/package.json` — types-only export, ESM-only
31. `includes/class-wp-mcp-ai-rest-mcp-methods.php` — `tools/list` hardening, `outputSchema` for `nvoos_get_profile`
32. Proposal 066 — client-quirk matrix, 2,048 / 20 KB / root-type ceilings, ~1,692 tools
33. Proposal 171 — MIT extraction and `bin/check-license-boundary.sh` precedent
34. Proposal 067 — Python train-worker sidecar precedent
35. Proposal 145 — OKF core extraction, the relicensing precedent

**Live distribution state (queried 2026-11-30)**

36. Official MCP Registry API, search `nvoos` — https://registry.modelcontextprotocol.io/v0/servers?search=nvoos
37. npm registry, `@nvdigitalsolutions/nvoos-mcp-bridge` — https://registry.npmjs.org/@nvdigitalsolutions/nvoos-mcp-bridge
38. Package source on `main` — https://github.com/nvdigitalsolutions/mcp-ai-wpoos/tree/main/packages/nvoos-mcp-bridge
