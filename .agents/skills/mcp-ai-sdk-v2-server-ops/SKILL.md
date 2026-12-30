---
type: Skill
name: mcp-ai-sdk-v2-server-ops
description: "Operational playbook for MCP HTTP servers on the @modelcontextprotocol/server v2 SDK: dual-era wire model (2026-07-28 modern dialect vs the 2025-era stateless fallback), modern request shape (params._meta envelope, SEP-2243 headers, server/discover), createMcpHandler + toNodeHandler, and the node:http conformance recipe. Use when serving MCP over Streamable HTTP with SDK v2 or debugging 400/-32020/-32602/500."
license: Proprietary. See LICENSE.txt
metadata:
  type: Skill
  plugin: mcp-ai-wpoos
---

# MCP SDK v2 Server Ops — dual-era wire playbook

## What this is

How to run an MCP **server** on `@modelcontextprotocol/server` v2.x
(`createMcpHandler` + `McpServer`) so it speaks **both** protocol eras the
SDK serves, and how to debug it when requests come back 400/500. Everything
below was reverse-engineered from the shipped dist and verified over a real
socket (2026-10-30, SDK 2.4.0 / `@modelcontextprotocol/node` 2.1.2). The
working reference implementation is `examples/nvoos-astro-velocity/mcp/`
(Proposal 095, PR #7301) — read it alongside this skill.

## The two eras in one endpoint

| | 2026-07-28 (modern) | 2025-era (legacy) |
|---|---|---|
| Negotiation | **`server/discover`** (there is NO `initialize` in the modern era) | `initialize` with `params.protocolVersion` |
| Per-request identity | `params._meta` envelope + SEP-2243 headers | sessionless (stateless fallback) |
| Response | `application/json`, `resultType: "complete"` stamp | `text/event-stream` |
| NV oOS MCP Apps client | `PROTOCOL_VERSION='2026-07-28'` — it speaks modern | fallback only |

`createMcpHandler(factory, { legacy: 'stateless' })` serves modern requests
natively and routes claim-less 2025 traffic to a per-request stateless
fallback (GET/DELETE → 405). `legacy: 'reject'` = modern-only endpoint (the
`isLegacyRequest(request)` export lets you branch by era in user land).

## Client compatibility: negotiation downgrades and legacy SSE

Verified against a production MCP aggregator client:

| Client `initialize` version | Server result | Consequence |
|---|---|---|
| `2026-07-28` | modern dialect | Streamable HTTP, no `initialize` |
| `2025-06-18` | `2025-06-18` | stateless fallback, works |
| `2025-11-25` | **downgraded to `2024-11-05`** | client switches to the legacy standalone-SSE path |

Two server behaviours to avoid:

1. **Do not downgrade a minor revision you can serve.** If the fallback accepts
   `2025-06-18`, accepting `2025-11-25` costs nothing and keeps clients on the
   supported path.
2. **`GET /mcp` with `Accept: text/event-stream` must be an SSE stream or an
   explicit `405` — never a JSON body.** Returning the discovery document to an
   SSE-only request leaves legacy clients waiting for a stream they never
   receive.

Symptom → cause → fix for the “zero tools, no error” stall:

- Client connects, shows no tools, logs nothing.
- `GET /mcp` with `Accept: text/event-stream` returned `application/json`.
- Client-side mitigation: disable the standalone SSE stream for that connector
  (Aperture exposes this as a per-connector Advanced option). Server-side fix:
  the two points above.

The NV oOS gateway implements both from `0.3.5` (`2025-11-25` in the
negotiation list; `405` for SSE GETs).

## Modern request shape (exact)

```json
{
  "jsonrpc": "2.0",
  "id": 1,
  "method": "tools/call",
  "params": {
    "name": "ping",
    "arguments": { "echo": "hi" },
    "_meta": {
      "io.modelcontextprotocol/protocolVersion": "2026-07-28",
      "io.modelcontextprotocol/clientCapabilities": {}
    }
  }
}
```

Headers (SEP-2243 — **required on every modern request POST**):

| Header | When required | Rule |
|---|---|---|
| `MCP-Protocol-Version` | always | must name a supported modern revision; must equal the envelope's claim |
| `Mcp-Method` | always | must equal the body `method` |
| `Mcp-Name` | `tools/call`, `prompts/get`, `resources/read`, `tasks/get|update|cancel` | must equal `params.name` / `params.uri` / `params.taskId` |

Rules that cost real debugging time:

- The envelope lives in **`params._meta`**, NOT at the JSON-RPC top level.
  The claim key is `io.modelcontextprotocol/protocolVersion` — **not**
  `spec-version` (that key was a wrong guess from an early session).
- Required envelope keys: `protocolVersion` + `clientCapabilities`
  (`{}` is valid — all capability fields are optional). `clientInfo` is
  optional (demoted to SHOULD by spec PR #3002).
- **Notifications are exempt** from the standard headers (envelope still
  required).
- `server/discover` result carries `supportedVersions` (modern revisions
  only — 2025 versions are negotiated via `initialize`, never listed).
- Every modern result is stamped `resultType: "complete"` (+
  `io.modelcontextprotocol/serverInfo` in `_meta`).
- **List and discover results must also carry cache hints.** `ttlMs` (how long
  the result stays fresh) *and* `cacheScope` — `"public"` when the catalogue is
  identical for every caller, `"private"` when it varies by authorisation — go
  on `server/discover`, `tools/list`, `prompts/list`, `resources/list`,
  `resources/templates/list` and `resources/read`. A hand-rolled server usually
  remembers `resultType` and forgets these two.
- **`Mcp-Name` may arrive Base64-encoded.** A value that is not header-safe is
  carried as `=?base64?<base64>?=` (the markers are case-sensitive), and the
  same rule applies to `Mcp-Param-<Name>` headers produced by
  `x-mcp-header`-annotated tool parameters. Decode *before* comparing with
  `params.name`, and reject a value that does not round-trip as Base64 instead
  of comparing the encoded text.
- A legacy `initialize` POST sent with a modern `MCP-Protocol-Version`
  header is rejected: **400 / -32020** ("an initialize request (legacy
  handshake) was sent with a modern MCP-Protocol-Version header").

## The validation ladder (what each failure looks like)

Order observed by the entry: era-classification → envelope → standard-header
→ client-capabilities → method-registry → request-params (in-band).
Ladder-origin errors map to HTTP statuses (`LADDER_ERROR_HTTP_STATUS`);
handler-produced errors stay **in-band on HTTP 200**.

| Symptom | Cause | Answer |
|---|---|---|
| 400 `-32020` "headers and body disagree" | missing/mismatched `Mcp-Method`, `Mcp-Name`, `MCP-Protocol-Version`; legacy initialize + modern header | fix headers, not the body |
| 400 `-32602` "missing the required per-request envelope key(s)" | envelope absent or keys missing (modern header present, no claim) | add `params._meta` |
| 400 `-32022` Unsupported protocol version | claim-less request on a modern-only endpoint | send the envelope (or keep `legacy: 'stateless'`) |
| 400 `-32600` invalid body / `-32700` | body not valid JSON-RPC / unreadable | check Content-Type `application/json` too (415) |
| **404 `-32601` Method not found** | the method does not exist at this endpoint, **or** it is gated behind a capability you never advertised (`prompts/list` with no prompts capability) | advertise it or drop the call. An unknown **tool** is a different answer: `-32602` on **HTTP 200**, because the method resolved and only the name did not |
| **500 `-32603` on EVERY request** | **the factory returned the wrong thing** — see the `registerTool` gotcha below | fix the factory |

## Wiring recipe (`createMcpHandler` + `toNodeHandler`)

```ts
import { McpServer, createMcpHandler } from '@modelcontextprotocol/server';
import { toNodeHandler, hostHeaderValidation, originValidation } from '@modelcontextprotocol/node';

const handler = createMcpHandler(() => buildServer(), {
  legacy: 'stateless', // or 'reject'
  onerror: (error) => console.error('[mcp]', error.message), // NEVER omit: 500s are silent otherwise
});
const nodeHandler = toNodeHandler(handler); // optional 3rd arg: pre-parsed body (see below)
```

- **Factory contract differs per era.** The legacy fallback calls
  `await product.connect(transport)` **directly on the factory result**; the
  modern path unwraps with
  `product instanceof McpServer ? product.server : product`. Return a fresh
  `McpServer` per call (stateless), and return the `McpServer` itself — see
  the gotcha.
- **`McpServer.registerTool(name, config, cb)` returns the registered tool
  record, NOT the server.** Chaining `.registerTool(...)` inside a factory
  (`new McpServer(...).registerTool(...)`) returns the tool → the handler
  crashes with `TypeError: Cannot read properties of undefined (reading
  '_supportedProtocolVersions')` → silent 500s. Assign to a variable and
  return the server.
- **A `.refine()`-ed zod schema cannot be `.extend()`-ed at registration.**
  `z.object(...).refine(...)` returns a `ZodEffects`, which has NO
  `.extend()`/`.partial()` methods — an `inputSchema` built that way throws
  at REGISTRATION time (`contentFieldsSchema.extend is not a function`),
  which kills EVERY tool call on the mount with `-32603 Internal server
  error` (even unrelated tools). Build variants from the plain
  `z.object` form and apply the `.refine()` separately per variant
  (`contentFieldsObject.extend({...}).refine(...)`). Unit-test one call
  from each family after touching a schema — registration errors surface
  as opaque -32603s.
- **Read the body first only if you pass it back:** if your wrapper drains
  the Node stream (auth inspection), pass the parsed body as
  `toNodeHandler(handler)(req, res, parsedBody)` — the SDK would otherwise
  clone an already-consumed stream. `bff.ts` in the storefront does exactly
  this.
- **Auth and guards live OUTSIDE the SDK entry.** The handler is
  deliberately validation-free (no token verification; `authInfo` is
  pass-through only). Put `hostHeaderValidation` / `originValidation`
  (non-browser clients send no Origin and pass) and your own token/session
  gate in front; answer denials yourself with a JSON-RPC error body (401,
  `-32001`) and **never** fall through.
- `onerror` is reporting-only — a 500 already happened; always set it to see
  the real exception.

## Conformance-test recipe (vitest + node:http)

Spin a real socket with the actual handler and POST raw JSON-RPC — no mocks
(see `examples/nvoos-astro-velocity/tests/mcp/handshake.test.ts`):

1. `createServer((req, res) => void handler(req, res))` on an ephemeral
   port; build the handler once per describe.
2. Cover **both eras**: `server/discover` (assert `supportedVersions`
   contains the modern revision + `resultType`), claim-less legacy
   `initialize` (assert `text/event-stream` + negotiated 2025 version),
   the legacy-initialize+modern-header 400 boundary, modern `tools/list`
   and `tools/call` with all three SEP-2243 headers, and one ladder
   rejection (e.g. missing `Mcp-Name`).
3. SSE parse helper: split on `\n`, keep `data: ` lines, join + `JSON.parse`
   (single-event responses only).
4. Write-auth tests: build a second server with a token env and assert
   401 fail-closed without credentials.

## Re-deriving shapes when the SDK changes

The `dist/` files are minified but greppable (and `node_modules` is excluded
from editor reads — use the terminal):

- `@modelcontextprotocol/server/dist/index.mjs` — `createMcpHandler`,
  `classifyEntryRequest`, `isLegacyRequest`, `standardHeadersOf`,
  `serveModern`/`serveLegacyRoute`, `createLegacyStatelessFallback`.
- `.../dist/src-DdvbAHrR.mjs` — `classifyInboundRequest`,
  `validateStandardRequestHeaders`, `MCP_NAME_HEADER_SOURCE`,
  `REQUIRED_ENVELOPE_KEYS`, `LADDER_ERROR_HTTP_STATUS`,
  `RequestMetaEnvelopeSchema`, `SUPPORTED_PROTOCOL_VERSIONS`.
- `.../dist/mcp-oHn3ureC.mjs` — `McpServer` wrapper (`.server` property),
  `installModernOnlyHandlers`, `registerTool` return value.

A 20-line probe script (real `node:http` + `fetch`) beats reading the code —
but get the **factory right first**: a broken factory produces misleading
500s that look like wire-shape failures. This exact trap wasted the
handshake session that produced this skill.

## WordPress/PHP stateless server (no SDK)

The standalone NV oOS wp.org plugins expose a tiny stateless JSON-RPC 2.0
MCP server in **plain PHP** (no `@modelcontextprotocol/server`), and the
same dual-era rules above apply. Reference: `docs/project/templates/mcp-server/`
(Docs Hub is the origin).

- **Endpoint:** a `^mcp/?$` rewrite + `template_redirect` dispatcher, with a
  REST fallback (`rest_url('<ns>/mcp')`) when permalinks are off. Discovery
  docs at `/.well-known/mcp{,/mcp.json,/server-card.json,/server-cards.json}`.
- **Dual-era:** `initialize` (legacy, negotiates `protocolVersion`) **and**
  `server/discover` (modern, `supportedVersions` + `resultType:"complete"` +
  `ttlMs`/`cacheScope`). `tools/list` also carries `ttlMs` + `cacheScope`.
- **SEP-2243 headers:** validate `MCP-Protocol-Version`, `Mcp-Method`,
  `Mcp-Name` (decode the `=?base64?…?=` sentinel before comparing) → `400
  -32020` on mismatch. Only enforce when a header is present (2025-era
  clients send none).
- **`GET` → `405`** with `Allow: POST` — never a JSON body to an SSE-only
  GET (the legacy SSE stall from §"Client compatibility").
- **`mcp_enabled` default ON** (absent key = enabled), matching Docs Hub.
- **Unknown tool** → `-32602` on HTTP **200**; oversized body → `413`;
  rate-limited → `429` + `Retry-After`; bad `Origin` → `403`.
- **Tool surface:** read-only by default, MCP `annotations`
  (`readOnlyHint`/`destructiveHint`/`idempotentHint`/`openWorldHint`), and
  handlers that reuse the plugin's own tool/REST classes standalone (never
  the NV oOS core-only `WP_MCP_AI_Tool_Interface` iface).

`docs/project/templates/port.py --which mcp` applies it to a plugin.

### Porting gotchas (learned — check these on every port)

- **Namespace-qualified global classes.** A plugin bootstrap that sits in a
  `namespace X;` file must call global classes as `\NV_oOS_...` (leading
  backslash). `class_exists( 'NV_oOS_Foo' )` with a literal finds the global
  class and passes the `if`, but the unqualified `NV_oOS_Foo::bar()` call is
  resolved to `X\NV_oOS_Foo` and **fatals**. Fixed in Forge Bridge +
  Content Graph (`NvoosForgeBridge\`, `NvoosContentGraph\`).
- **Class-name mismatch on the bootstrap check.** Design System's bootstrap
  guarded on `class_exists( 'NV_oOS_NDS_MCP_Routes' )` but the class was
  `NV_oOS_Design_System_MCP_Routes` — the `/mcp` route silently never
  registered even though nothing fatalled. Grep the class name actually
  declared in `includes/mcp/` against the `class_exists()` guard.
- **Template placeholders must be angle-bracket tokens.** `port.py` replaces
  `<prefix>` / `<PREFIX>` / `<slug>` etc. A bare `prefix_mcp_route` is *not*
  replaced, so every ported plugin shares the same query var, option key and
  filter name (they collide when several plugins load together, e.g. the NV
  oOS fleet bundle). The template now uses `<prefix>_mcp_*` (e.g.
  `nvoos_content_graph_mcp_*`). After a port, `grep -rn 'prefix_mcp'` must be
  empty.
- **MCP parity = `mcp_enabled` default ON** in every port (absent key =
  enabled), not just Docs Hub. Verify the default with a read of
  `is_enabled()`.

## References

- `examples/nvoos-astro-velocity/mcp/bff.ts` — canonical dual-era wiring
- `examples/nvoos-astro-velocity/tests/mcp/handshake.test.ts` — conformance suite
- `docs/project/templates/mcp-server/` — WordPress/PHP stateless server template (no SDK)
- `docs/project/proposals/095-astro-design-system-mcp-research.md` — SDK v2 selection rationale
- Related: `mcp-ai-wpoos-astro-storefront` (storefront ops), `mcp-ai-artcraft-ops` (generic MCP handshake debugging for third-party servers)
