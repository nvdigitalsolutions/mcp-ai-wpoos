# NV oOS contract fixture

A zero-dependency HTTP server that replays the two contracts the bridge
consumes. It lets the bridge be developed and tested without a WordPress or
Laravel instance.

## Run

```sh
node fixtures/nvoos-fixture/server.mjs --port 4319
```

Every request except `/health` requires:

```
Authorization: Bearer test-token
```

## Endpoints

| Runtime | Method | Path |
|---|---|---|
| WordPress | GET | `/wp-json/mcp-ai/v1/features` |
| WordPress | GET | `/wp-json/mcp-ai/v1/assistants` |
| WordPress | POST | `/wp-json/mcp-ai/v1/chat` |
| Laravel | GET | `/api/v1/features` |
| Laravel | GET | `/api/v1/assistants` |
| Laravel | POST | `/api/v1/assistants/1/test` |

## Scenarios

Send `X-Fixture-Scenario: <name>` (or `?scenario=<name>`) on a request:

`401`, `403`, `409`, `429` (with `Retry-After: 30`), `500`, `badjson`,
`timeout` (10 s), `sse` (WordPress chat only).

## Self-check

```sh
node fixtures/nvoos-fixture/contract-check.mjs
```

The check starts the server on an ephemeral port, asserts both manifests, both
chat shapes, the SSE fallback and the error variants, then exits non-zero on
failure.
