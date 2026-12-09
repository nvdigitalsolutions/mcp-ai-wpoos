# LangGraph agent — two MCP tools, one trace id

A smallest-useful example of the A4-6 slice: a LangGraph node calls two NV oOS
MCP tools, and both calls carry the same W3C trace id, so the audit export can be
joined to the agent's own log.

## Why the trace id matters

The audit chain is only useful if a row can be found from the thing that failed.
The recorder takes the trace id from `traceparent`, then `X-Trace-Id`, then
`X-Request-Id`, and stores the **32-hex trace-id component** — not the whole
header — so it matches what every OpenTelemetry backend calls a trace id.

`agent.py` prints that id before it does any work. If the run fails, the id is
already on the operator's screen.

## Run it

```sh
pip install -r requirements.txt

export MCP_ENDPOINT=https://client.example.test/wp-json/mcp-ai/v1/mcp
export MCP_ISSUER=https://idp.example.test/
export MCP_TOKEN_ENDPOINT=https://idp.example.test/oauth/token
export MCP_CLIENT_ID=pilot-agent
export MCP_CLIENT_SECRET=...

python agent.py
```

Output:

```
trace_id=4bf92f3577b34da6a3ce929d0e0e4736
tokens_get: ok
attributes_list: ok
```

Then find the audit rows for that run:

```sh
wp mcp-ai audit tail --trace-id 4bf92f3577b34da6a3ce929d0e0e4736
```

## The two tools

`tokens_get` and `attributes_list` are read-only and safe. Once the tenant column
exists (PD-3), point the example at `db_select` — that is the demo the pilot
scorecard measures.

## What the example deliberately does not do

- It does not hard-code a secret; the client secret comes from the environment.
- It does not log a token. `tokens.headers()` returns the header, and the client
  never prints it.
- It retries once on `McpAuthError` with a fresh token, because a 401 usually
  means the token was revoked rather than that the caller is unauthorised.

## Without LangGraph

`agent.py` imports LangGraph inside `build_graph()`, so `python agent.py
--trace-only` and the package's tests work without the dependency installed.
