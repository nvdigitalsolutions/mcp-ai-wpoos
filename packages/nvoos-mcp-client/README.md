# @nvdigitalsolutions/nvoos-mcp-client

MCP **Streamable HTTP** client for the `2026-07-28` dialect. Zero runtime
dependencies, ESM, TypeScript types included.

It speaks the stateless revision the way the specification requires: `Mcp-Method`
on every request, `Mcp-Name` only on the methods that address a single resource,
the `params._meta` per-request capability envelope, and a fresh UUID id per call.
It understands MRTR (`resultType: "input_required"`) and surfaces it rather than
retrying, because a client cannot invent the answers.

## Why this exists

The same 84 lines had been written three times across the estate. This package is
the one copy: extracted from the Astro Bridge's `src/lib/mcp-client.ts`, which
carried the most complete conformance test, and generalised so other consumers
stop re-deriving the wire.

That test did not change. `test/wire.test.ts` is the original with only its import
path and SPDX header edited, so any behavioural regression in the extraction
fails a test that was written before the extraction existed.

## Install

```bash
npm install @nvdigitalsolutions/nvoos-mcp-client
```

## Use

```js
import { createMcpClient } from '@nvdigitalsolutions/nvoos-mcp-client';

const mcp = createMcpClient({
	endpoint: 'https://cms.example.com/wp-json/mcp-ai/v1/mcp',
	headers: { Authorization: 'Bearer cred_xxx' },
});

const page = await mcp.listTools();          // { tools, nextCursor? }
const result = await mcp.callTool('tokens_get', { include_groups: false });
```

Same-origin surfaces can keep the default instance, which is what the Astro
Bridge does:

```js
import { mcpCall } from '@nvdigitalsolutions/nvoos-mcp-client';

const theme = await mcpCall('theme_get');    // POST /mcp
```

## Options

| Option | Default | Notes |
|---|---|---|
| `endpoint` | `/mcp` | Full URL or same-origin path |
| `fetch` | global `fetch` | Resolved per call, so a test can stub it after import |
| `protocolVersion` | `2026-07-28` | Sent as both the header and the `_meta` value |
| `credentials` | unset | Omitted so fetch's `same-origin` default applies |
| `headers` | `{}` | For auth. Protocol headers always win over these |
| `unauthorizedMessage` | see below | Message carried by `McpAuthError` |
| `validateResult` | none | Hook to check `structuredContent` against `outputSchema` |
| `generateId` | `crypto.randomUUID` | JSON-RPC id source. Injectable so the conformance vectors can pin the id and compare a literal body |

### The default 401 message

`unauthorizedMessage` defaults to:

```
write tools require a manager session — sign in again
```

That string is surface-specific and is retained verbatim so the Astro Bridge's
conformance test keeps passing unmodified. **Match on `McpAuthError`, not the
text.** A caller in another product should pass its own message.

## Results

`callTool` resolves in this order:

1. `result.structuredContent`, when present (the `2026-07-28` structured path);
2. otherwise `JSON.parse(result.content[0].text)`;
3. otherwise the raw `result`.

If a tool declares `outputSchema`, the server **must** return conforming
`structuredContent` and clients **should** validate it — that is what
`validateResult` is for.

## Errors

| Class | When |
|---|---|
| `McpAuthError` | HTTP 401 |
| `McpProtocolError` | Any other non-ok status |
| `McpToolError` | The body carries a JSON-RPC `error` (`code` preserved) |
| `McpInputRequiredError` | MRTR `input_required`; carries `requests` |

All extend `McpError`.

## Conformance

`conformance/wire.json` is the wire contract, in data. It is language-neutral,
and the Python package `packages/nvoos-mcp-client-py` runs the same bytes — so a
case only one language satisfies is a contract defect, not a passing test.

```bash
npm run test:conformance   # rebuilds dist, then node --test test/conformance.test.mjs
```

Two things to know about this suite:

- **It runs the built client, not the source.** That is what consumers install,
  and CI asserts the committed `dist/` matches a fresh `tsc` build so the vectors
  cannot pass against a stale artefact.
- **It uses `node --test`, not vitest.** This package declares no
  `devDependencies`, so `npm test` (vitest) cannot run from a clean checkout — a
  pre-existing gap recorded as finding F-6 in the implementation plan. The vector
  runner needs nothing but Node.

The vector file records one deliberate deviation from the specification in its
`knownDeviations` block: both clients send `Accept: application/json` rather than
`application/json, text/event-stream`, because neither parses an SSE response
(see *Not included, on purpose* below). Advertising a stream we cannot read would
be a worse failure than a narrower `Accept`, so the deviation is recorded instead
of silently conformed to.

## Licence

MIT. Extracted from `addons/nvoos-astro-bridge/src/`, which carries its own MIT
grant; the rest of that addon remains proprietary. See `LICENSE` for the
provenance note (Proposal 174, decision L-1).

## Not included, on purpose

Retries, backoff, queues and caching policy. `nvoos-http-client` and
`nvoos-sse-client` already own those; this client composes them rather than
duplicating them. No streaming/SSE path yet either — `tools/call` and
`tools/list` are request/response.

That last omission is why the `Accept` header is `application/json` alone, and
why `conformance/wire.json` records it as a known deviation from the transport
specification's `application/json, text/event-stream` requirement rather than
pretending to support a media type this client cannot parse.
