# `@nvdigitalsolutions/nvoos-mcp-tool-pack`

A first-party MCP server that **authors** its own tools. It is the counterpart to
the estate's proxies: `addons/mcp-gateway` re-publishes an upstream catalogue,
`addons/nvoos-astro-bridge` adapts a running WordPress site, and this pack has no
upstream — the tools, their schemas, and their annotations are defined here.

It exists to prove the boundary drawn in
[Proposal 174](../../docs/project/proposals/174-polyglot-boundary-and-cross-language-sdk-proposal.md):
non-PHP languages enter the estate as **clients, gateways, and sidecars over the
MCP wire**, never as a translation of `lib/core`. This package is the "authors its
own tools" case made concrete, in JavaScript, with zero runtime dependencies.

## What it serves

Three deterministic, read-only, closed-domain utilities. They were chosen because
they are the shape of tool a model can be trusted to call repeatedly: no network,
no filesystem, no credentials, no writes.

| Tool | Purpose | Bounds |
| --- | --- | --- |
| `crypto_digest` | Digest a UTF-8 string (`sha256`, `sha512`, `sha1`) | 1,000,000 bytes of input |
| `json_pointer_query` | Resolve an RFC 6901 pointer | 2,048-character pointer |
| `regex_extract` | Return matches and named groups | 200,000 chars of text, 1,000-char pattern, 1,000 matches |

`crypto_digest` deliberately takes **no key**. A hash tool that accepted one would
invite callers to pass credentials through a model's tool arguments, where they
land in transcripts and vendor logs. Signing belongs in a server-side integration,
not in an agent-callable surface.

## The wire contract

The server speaks `2026-07-28` and answers `2025-11-25` over a narrow legacy lane.

### Modern requests (`2026-07-28`)

Every request is a POST to `/mcp` carrying three things beyond the JSON-RPC body:

| Header | Required for | Enforced |
| --- | --- | --- |
| `MCP-Protocol-Version` | every request | must equal `params._meta["io.modelcontextprotocol/protocolVersion"]` |
| `Mcp-Method` | every request | must equal the body `method` |
| `Mcp-Name` | `tools/call` | must equal `params.name` after Base64-sentinel decoding |

`params._meta` must carry `io.modelcontextprotocol/protocolVersion` and
`io.modelcontextprotocol/clientCapabilities`. There are **no sessions**: no
handshake, no `Mcp-Session-Id`, no GET stream. `server/discover` replaces
`initialize`.

### Legacy lane (`2025-11-25`)

A request with **neither** an `MCP-Protocol-Version` header **nor** `params._meta`
is answered in the `2025-11-25` body shape — this is what a client that fell back
to `initialize` will send. The lane is POST-only and session-less: we never mint
or echo `Mcp-Session-Id`, never open a GET stream, and never resume one. Set
`MCP_TOOLPACK_ALLOW_LEGACY=0` to serve `2026-07-28` exclusively.

### Results

Every modern result carries `resultType: "complete"` and
`_meta["io.modelcontextprotocol/serverInfo"]`. `server/discover` and `tools/list`
additionally carry `ttlMs` and `cacheScope` (`"public"` — the catalogue is
identical for every caller holding the token).

### Errors — two channels, deliberately

| Situation | Channel | Code | HTTP |
| --- | --- | --- | --- |
| Unparseable body | JSON-RPC error | `-32700` | 400 |
| Not a JSON-RPC request, bad `id`, array body | JSON-RPC error | `-32600` | 400 |
| Missing/duplicate `MCP-Protocol-Version`, `Mcp-Method`, `Mcp-Name` | JSON-RPC error | `-32020` | 400 |
| Header and body disagree | JSON-RPC error | `-32020` | 400 |
| Unsupported version | JSON-RPC error + `data.supported` | `-32022` | 400 |
| `_meta` field missing | JSON-RPC error | `-32602` | 400 |
| Unknown **tool** | JSON-RPC error | `-32602` | 200 |
| Unknown **method** | JSON-RPC error | `-32601` | 404 |
| Tool ran and failed (bad argument, bound exceeded) | result with `isError: true` | — | 200 |
| Origin not allow-listed | JSON-RPC error, no `id` | `-32600` | 403 |
| Missing/incorrect token | plain JSON `{error}` | — | 401 |
| Non-JSON `Content-Type` | JSON-RPC error | `-32600` | 415 |
| Body over the cap | JSON-RPC error | `-32600` | 413 |

The last-but-one row matters most: a *broken call* is a protocol error, but a
*valid call that failed* is a result with `isError: true`, so the model can read
the reason and retry with different arguments. Collapsing the two would make
self-correction impossible.

## Security posture

- **`Origin` is validated on every request.** A present-but-invalid origin is
  HTTP 403. This is the DNS-rebinding defence and it is a `MUST`, not hardening.
- **The bind default is `127.0.0.1`.** Exposing the server is an explicit act.
- **The token is required to start**, in every environment. There is no
  "development mode" that skips auth.
- **Comparison is constant time.** Both sides are SHA-256 hashed before
  `timingSafeEqual`, which requires equal-length buffers; hashing avoids both the
  throw on unequal lengths and the length leak from padding.
- **One rotation window.** `MCP_TOOLPACK_TOKEN_PREVIOUS` is accepted while set, so
  a rotation is not a silent outage. Clearing it is manual and deliberate.
- **No CORS.** The token travels in `X-MCP-Token`, which a browser must preflight.
  A browser client is unsupported by construction, which is the intent.
- **Logs carry no arguments and no token** — method, path, status, duration only.

## Run

```sh
cp .env.example .env          # then set MCP_TOOLPACK_TOKEN
MCP_TOOLPACK_TOKEN="$TOKEN" node src/index.js
```

```sh
# Liveness — unauthenticated, deliberately minimal.
curl -s http://127.0.0.1:3000/healthz

# Discover.
curl -s http://127.0.0.1:3000/mcp \
  -H "Content-Type: application/json" \
  -H "X-MCP-Token: $TOKEN" \
  -H "MCP-Protocol-Version: 2026-07-28" \
  -H "Mcp-Method: server/discover" \
  -d '{"jsonrpc":"2.0","id":1,"method":"server/discover","params":{"_meta":{"io.modelcontextprotocol/protocolVersion":"2026-07-28","io.modelcontextprotocol/clientCapabilities":{}}}}'

# Call.
curl -s http://127.0.0.1:3000/mcp \
  -H "Content-Type: application/json" \
  -H "X-MCP-Token: $TOKEN" \
  -H "MCP-Protocol-Version: 2026-07-28" \
  -H "Mcp-Method: tools/call" \
  -H "Mcp-Name: crypto_digest" \
  -d '{"jsonrpc":"2.0","id":2,"method":"tools/call","params":{"name":"crypto_digest","arguments":{"text":"abc"},"_meta":{"io.modelcontextprotocol/protocolVersion":"2026-07-28","io.modelcontextprotocol/clientCapabilities":{}}}}'
```

## Test

```sh
npm test          # node --test, no dependencies
```

The suite covers the header contract, both error channels, the legacy lane, the
`Origin` and auth gates, the body cap, and each tool's bounds.

## Configuration

| Variable | Default | Notes |
| --- | --- | --- |
| `MCP_TOOLPACK_TOKEN` | — | **Required.** Server refuses to start without it. |
| `MCP_TOOLPACK_TOKEN_PREVIOUS` | empty | Accepted for one rotation window. |
| `HOST` | `127.0.0.1` | Loopback by default. |
| `PORT` | `3000` | |
| `MCP_TOOLPACK_ALLOWED_ORIGINS` | loopback forms of `HOST:PORT` | Comma-separated; replaces the default list. |
| `MCP_TOOLPACK_MAX_BODY_BYTES` | `1048576` | Requests over the cap answer 413. |
| `MCP_TOOLPACK_ALLOW_LEGACY` | `1` | `0` serves `2026-07-28` only. |
| `LOG_LEVEL` | `info` | `silent`, `warn`, `error`, or `info`. |

## Neighbours

| Path | Relationship |
| --- | --- |
| `lib/core/` | The orchestration kernel. **Not** translated and not depended on; this pack is a peer speaking the wire. |
| `packages/nvoos-mcp-client/` | The client half of the same dialect. Its wire tests and this server's tests describe the two sides of one contract. |
| `packages/nvoos-mcp-bridge/` | A GPL bridge shim, byte-synced from `bin/mcp-bridge.js`. Unrelated surface. |
| `addons/mcp-gateway/` | A proxy that re-publishes an upstream catalogue. This pack has no upstream. |
| `addons/nvoos-astro-bridge/` | Adapts a *running WordPress site*'s tools. This pack defines its own. |

Load alongside `.context/tool-registry.md` and `.context/rest-api.md` when editing
this folder.

## Licence

MIT. See [`LICENSE`](LICENSE) — including the provenance note explaining why a
folder under `addons/` is not GPL: it contains no WordPress-derived code, links no
WordPress runtime, and is distributed as an independent package. The shared
kernel and the standalone packages in this repository are MIT; WordPress-resident
code and the distribution channel are GPL-3.0-or-later. See
Proposal 174 §1 (licensing doctrine) for the full rule set.

Proposal: `docs/project/proposals/174-polyglot-boundary-and-cross-language-sdk-implementation-plan.md` (Phase 3).
