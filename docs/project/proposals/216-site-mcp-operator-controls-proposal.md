# 216 — Site MCP operator controls: runtime enable switch + tool allowlist

Status: **implemented** · Date: 2026-12-20 · Owner: forge/astro track
Builds on: 095/107 (velocity `/mcp`), 182 (forged-site MCP surface), 215 (gateway resilience).

## 1. Summary

Proposal 182 gave managed forged sites a read/ops `/mcp` surface with a
credential model (anonymous reads, site tokens, manager session, direct OAuth)
and a read/write **envelope**. Two operator controls that other agent-facing
surfaces already have are still missing, and the reference velocity app has
neither:

1. **A runtime enable switch.** Today "disabled" means *scaffold without
   `deploy.mcp`* (the route is never emitted). There is no operator kill-switch
   to turn a live `/mcp` off without redeploying the bundle, and no way to
   mirror docs-hub's `mcp_enabled` semantics (disabled ⇒ `404`, route not
   advertised).
2. **A per-tool allowlist.** The envelope decides read vs write, but an operator
   cannot narrow the exposed tool set (e.g. expose only `site_status` +
   `eca_list` on a public site, or hide `screenshot`). The spec explicitly
   permits `tools/list` to vary by authorization; an allowlist is a second,
   operator-owned narrowing on top of the scope filter.

This proposal adds both to the **canonical site-MCP runtime**
(`examples/nvoos-astro-forge/templates/site-mcp/`) and brings **velocity** to
parity, so every future forged or standalone Astro site gets the same knobs.

## 2. Research — what industry practice supports

Sources (researched 2026-12-20): MCP Authorization guide (protocol version
2026-07-28), MCP Security Best Practices, 2026 hardening checklists (nextctl,
Red Hat, bex.co, digitalapplied), and MCP server-card discovery (SEP-1649 /
SEP-2127).

- **Authorization is optional but recommended** for user-specific data; what the
  spec mandates is *how* you protect an endpoint once chosen — fail closed, no
  credential leakage in logs, rate-limit and time out every call, validate
  `Host`/`Origin`, audit every tool call, keep HTTP stateless. The site runtimes
  already satisfy these; this proposal does not loosen any of them.
- **Least privilege / scope minimisation** is a recurring recommendation:
  expose the smallest tool set a principal needs. The site runtime already
  filters `tools/list` by scope; an explicit allowlist is the operator-owned
  axis of the same control.
- **Operator kill-switch pattern:** the docs-hub `mcp_enabled` setting returns
  `404` with an empty body when off, so the endpoint is not advertised and no
  handler runs. Mirroring that in the Node runtimes gives one consistent
  disable semantic across the WordPress and Astro surfaces.
- **Discovery:** server-card / PRM routes should only be advertised while the
  endpoint is actually served; a disabled `/mcp` must not publish discovery
  metadata.

## 3. Scope

### In scope

- `NVOOS_MCP_ENABLED` (default `1`/unset = enabled) — when `0`/`false`, the
  `/mcp` handler answers `404` with an empty body **before** rate limiting,
  Host/Origin validation or auth, and the PRM route is not served.
- `NVOOS_MCP_TOOLS` — a comma-separated tool-name allowlist. Empty = all tools
  the caller's scopes permit (current behaviour). A non-empty list intersects
  the scope-filtered set: a tool not in the list is hidden from `tools/list`
  and rejected on `tools/call` with `-32601` (Method not found / unknown tool).
- Both knobs implemented in the canonical site-MCP runtime and in velocity's
  `mcp/` so the two stay in parity.
- The scaffold emits `NVOOS_MCP_TOOLS` only when the profile sets it; the
  default scaffold is unchanged.
- Tests: enable-switch matrix, allowlist filtering, and parity-gate updates.

### Follow-on: header Connect AI menu (requested 2026-12-20)

Port docs-hub's header **Connect AI** menu (`addons/docs-hub/src/components/ConnectMenu.tsx`)
to the forged-site header so visitors can connect agents to the site MCP:

- The scaffold emits a `manifest.mcp` block (`enabled`, `url`, `installCommand`)
  only when `deploy.mcp` is enabled (public URLs only — no secret).
- `templates/blog/src/components/ConnectMenu.astro` renders a header button
  **only when `manifest.mcp.enabled`** (same presence gate as docs-hub's
  `mcp_enabled`). Menu items mirror docs-hub: copy MCP URL, copy
  `claude mcp add --transport http nvoos-site <url>` command, open `/llms.txt`,
  open the current page as Markdown. Delegated document-level listeners so it
  survives ClientRouter swaps (the ThemeToggle / Proposal 104 Defect A lesson).
- Wired into `Base.astro`'s header-actions slot next to the theme toggle.
- `astro check` (eca preset gate) must stay green.

### Non-goals

- No new credential modes or OAuth changes (182 §4.4 stands).
- No per-tool scope changes; `tools/scopes.ts` remains the single source of a
  tool's required scope.
- No anonymous write access, no change to the fail-closed order (rate → Host →
  Origin → credentials → scope → SDK). The enable check is added *before* rate
  limiting as a pure short-circuit.
- No docs-hub change (its `mcp_enabled` is the reference, not a target).

## 4. Design

### 4.1 Enable switch

`runtimeFromEnv` / the BFF construction reads `NVOOS_MCP_ENABLED`. Disabled is
checked as the first line of the handler and returns `404` + empty body. The
PRM handler is not returned from `createSiteMcp` when disabled (the front
controller then serves nothing at that path). Velocity mirrors this in
`createAstroMcpNodeHandler`.

Semantics: unset or any value other than `0`/`false` ⇒ enabled (default-on
preserves Proposal 182 behaviour for the ECA pilot). This is the inverse default
of docs-hub only in representation — both default to *enabled*.

### 4.2 Tool allowlist

- Parsed once at construction: `NVOOS_MCP_TOOLS` → `Set<string>` (trimmed,
  lower-cased, empty entries dropped). Empty set ⇒ no narrowing.
- `toolNamesFor(runtime, scopes)` gains an allowlist parameter: it filters the
  scope-permitted names through the allowlist.
- `buildServer` registers only the allowlisted tools. `bff.ts` rejects a
  `tools/call` whose tool is not allowlisted with a JSON-RPC `-32601`
  (HTTP 200, matching the "unknown tool" contract in 182 §4.4: valid principal,
  `-32602`/`-32601` at HTTP 200).
- The allowlist never widens access: a write tool in the allowlist still needs
  `mcp:write`; a read tool still needs `mcp:read` unless `reads: 'public'`.

### 4.3 Config emission (scaffold)

`lib/site-mcp-config.ts` accepts `tools?: string[]` on the MCP options object
and emits `NVOOS_MCP_TOOLS=<csv>` in the env table only when present. The
`enabled` knob is emitted only if the profile opts out at deploy time; default
stays implicit-enabled (no env emitted) to keep existing profiles byte-stable.

## 5. Implementation plan

1. Site-MCP runtime
   - `templates/site-mcp/server.ts`: allowlist parse + `toolNamesFor` filter +
     `buildServer` registration guard; `runtimeFromEnv` reads `NVOOS_MCP_TOOLS`
     and `NVOOS_MCP_ENABLED`.
   - `templates/site-mcp/bff.ts`: disabled short-circuit (404) before rate
     limit; PRM omitted when disabled; unknown/disallowed tool call → `-32601`.
   - `templates/site-mcp/README.md`: document both env vars.
2. Velocity parity — `examples/nvoos-astro-velocity/mcp/server.ts` +
   `bff.ts`: same enabled flag and allowlist; `auth.ts`/`ratelimit.ts` untouched
   (they are the byte-identical files).
3. Config surface — `lib/site-mcp-config.ts`: `tools?: string[]` + env line;
   `lib/types.ts` JSDoc.
4. Parity gate — `bin/check-astro-app-parity.mjs`: assert the enabled check
   precedes rate limiting in both BFFs and that both runtimes read
   `NVOOS_MCP_ENABLED` / `NVOOS_MCP_TOOLS`.
5. **Tests + docs** — `examples/nvoos-astro-forge/tests/site-mcp-*.test.ts` and
   `examples/nvoos-astro-velocity/tests/mcp/*`: add cases for 404-when-disabled,
   allowlist filtering, and disallowed-tool rejection.
6. **Header Connect AI menu** — `manifest.mcp` emission, `ConnectMenu.astro`,
   `Base.astro` wiring, tests (`site-mcp-scaffold`), eca preset `astro check`.

## 6. Acceptance criteria

- With `NVOOS_MCP_ENABLED=0`, any request to `/mcp` returns `404` (empty body);
  the PRM route is absent.
- With `NVOOS_MCP_TOOLS=site_status,eca_list`, `tools/list` (as a read-scoped
  principal) returns exactly those tools; calling `eca_get` is rejected with
  `-32601`; calling `tokens_set` is rejected (allowlist + scope).
- With `NVOOS_MCP_TOOLS` unset, behaviour is byte-for-byte the current one.
- The parity gate passes, including the new enable/allowlist assertions.
- Existing 44 site-MCP tests plus the velocity MCP tests remain green.

## 7. Rollback

Each change is additive and env-gated: reverting the two BFF short-circuits and
the `toolNamesFor` filter restores current behaviour. No datastore or profile
migration is involved.
