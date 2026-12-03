# nvoos-mcp-client

MCP **Streamable HTTP** client for the `2026-07-28` dialect, in Python. Standard
library only — no runtime dependencies — with type information inline (PEP 561).

It is the Python half of a two-language contract. The wire behaviour is defined
once, in `conformance/wire.json`, and both this package and the TypeScript
package of the same name are tested against that file byte-for-byte. Neither is
the reference implementation: if the two ever disagree, the vectors win and the
implementation that drifted is the defect.

## Why a second client

Proposal 174 exists to answer one question — should the PHP core be translated
to TypeScript or Python, or adopted by them? The answer was **neither**: the
core stays PHP, and other languages join as clients, gateways and sidecars over
the MCP wire.

A port that merely translated the TypeScript source would not prove anything —
it would prove one person can transliterate. Re-deriving the client from
language-neutral vectors does prove the thing that matters: the contract is not
TypeScript-shaped.

## Install

```sh
pip install nvoos-mcp-client
```

Python 3.10 or newer.

## Use

```python
from nvoos_mcp_client import create_mcp_client

client = create_mcp_client(endpoint="https://example.test/mcp")

page = client.list_tools()
print([tool["name"] for tool in page["tools"]])

value = client.call_tool("tokens_get", {"include_groups": False})
```

Every request carries the `2026-07-28` obligations the server will enforce:
`MCP-Protocol-Version` on every request, `Mcp-Method` mirroring the body method,
`Mcp-Name` only on `tools/call`, and the `params._meta` envelope with
`io.modelcontextprotocol/protocolVersion` and
`io.modelcontextprotocol/clientCapabilities`. A fresh id is generated per call.

## Authentication

OAuth is optional and stays dependency-free. `TokenProvider` performs the
client-credentials grant with the RFC 8707 `resource` indicator, caches the token
keyed by issuer, and hands back a header the client already knows how to use:

```python
import os

from nvoos_mcp_client import TokenProvider, create_mcp_client

tokens = TokenProvider(
    issuer="https://idp.example.test/",
    token_endpoint="https://idp.example.test/oauth/token",
    client_id="pilot-agent",
    client_secret=os.environ["MCP_CLIENT_SECRET"],
    resource="https://client.example.test/wp-json/mcp-ai/v1/mcp",
    scope="db:read",
)

client = create_mcp_client(
    endpoint="https://client.example.test/wp-json/mcp-ai/v1/mcp",
    headers=tokens.headers(),
)
```

Three `2026-07-28` obligations are implemented rather than assumed:

- **PKCE S256.** `PkcePair` derives the challenge; the RFC 7636 Appendix B vector
  is asserted in the tests.
- **Resource indicators.** `resource` is sent on both the authorization and the
  token request, so the token is minted for this MCP resource.
- **Issuer-bound credentials.** The cache key is `(issuer, resource, client_id)`;
  a token from one authorization server is never replayed against another.

For a user-delegated flow, build the redirect with `authorization_url(...)`,
keep `pair.verifier` for the callback, and check the returned `iss` with
`validate_issuer(...)` before redeeming the code (RFC 9207).

`Token.__repr__` and `TokenError` are redacted: the access token never appears in
a repr, a log line, or an error message.

A 401 from the resource server raises `McpAuthError`. The token may simply have
been revoked, so the recovery is one line:

```python
from nvoos_mcp_client import McpAuthError

try:
    value = client.call_tool("db_select", args)
except McpAuthError:
    tokens.invalidate()
    client = create_mcp_client(endpoint=endpoint, headers=tokens.headers())
    value = client.call_tool("db_select", args)
```

## Tracing

Pass a trace id and every request carries a W3C `traceparent`. The NV oOS audit
recorder stores the **32-hex trace-id component**, so the audit row matches what
an OpenTelemetry backend calls a trace id:

```python
from nvoos_mcp_client import create_mcp_client, new_trace_id

trace_id = new_trace_id()          # 32 lowercase hex, never all zero
client = create_mcp_client(endpoint=..., trace_id=trace_id)
client.call_tool("tokens_get", {})
print(trace_id)                     # the same value the audit row carries
```

A fresh parent id is generated per request, because each call is its own span.
`format_traceparent()` is exported for callers that already hold a trace id from
their own instrumentation.

## Errors

Branch on the type, not the message. The split is the information:

| Exception | Means | Recovery |
| --- | --- | --- |
| `McpAuthError` | HTTP 401 | Sign in again |
| `McpProtocolError` | Transport or JSON-RPC protocol failure | Retry |
| `McpToolError` | The server returned a JSON-RPC error (`.code`) | Change the arguments |
| `McpInputRequiredError` | MRTR: the server needs an answer (`.requests`) | Surface it to the caller |

`McpInputRequiredError` is surfaced rather than retried, because a client cannot
invent the answers the server is asking for.

## Resolution order

`call_tool` returns `result.structuredContent` when present, otherwise the first
text content entry parsed as JSON, otherwise the raw `result`. That order is
part of the contract, not an implementation detail — the vectors pin it, and the
TypeScript client does the same.

## Transports

The default transport is `urllib`, so the package installs nothing. It requires
an **absolute** endpoint: the `/mcp` default is a *path*, which is what a browser
client needs and what the vectors pin, but it means nothing to `urllib` — the
constructor says so rather than failing with `unknown url type`.

Supply your own for a proxy, a custom TLS policy, or a test:

```python
def transport(url, init):
    # init: {"method", "headers", "body"}
    ...
    return Response(status=200, status_text="OK", body='{"jsonrpc":"2.0",...}')

client = create_mcp_client(endpoint="https://example.test/mcp", transport=transport)
```

`generate_id` is injectable for the same reason: deterministic ids are what let
the conformance vectors compare a literal request body.

## Conformance

```sh
uv run pytest
python scripts/sync-vectors.py --check   # vectors still match the TypeScript package
```

`tests/test_conformance.py` runs every vector plus the two cross-language guards:
that the vector file is intact, and that the copy has not drifted.

The vectors record one **known deviation**: both clients send
`Accept: application/json` rather than the specification's
`application/json, text/event-stream`, because neither parses an SSE response and
advertising a stream we cannot read is a worse failure than a narrower `Accept`.
It is recorded in `knownDeviations` in the vector file rather than silently
conformed to.

## Licence

MIT. No code is shared with the GPL WordPress plugin; the conformance vectors are
copied from a sibling MIT package in the same repository.
